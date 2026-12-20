<?php
if (session_status() === PHP_SESSION_NONE) { @session_start(); }
if (!function_exists('pushCrudUndoSnapshot')) {
    function pushCrudUndoSnapshot(string $label, string $entity, array $rows): void {
        if (!isset($_SESSION['pt_crud_undo_stack']) || !is_array($_SESSION['pt_crud_undo_stack'])) { $_SESSION['pt_crud_undo_stack'] = []; }
        $_SESSION['pt_crud_undo_stack'][] = ['label' => $label, 'entity' => $entity, 'rows' => $rows, 'time' => date('d/m/Y H:i:s')];
        if (count($_SESSION['pt_crud_undo_stack']) > 15) { array_shift($_SESSION['pt_crud_undo_stack']); }
    }
}
$ptUndoCount = isset($_SESSION['pt_crud_undo_stack']) ? count($_SESSION['pt_crud_undo_stack']) : 0;
$ptLastUndoLabel = $ptUndoCount > 0 ? ($_SESSION['pt_crud_undo_stack'][$ptUndoCount - 1]['label'] ?? 'Last Action') : '';
$ptIsAdminUser = (($_SESSION['role'] ?? '') === 'admin');
?>
<style>
.pt-optc-row{transition:background .16s ease,box-shadow .16s ease;cursor:pointer}.pt-optc-row:hover{background:rgba(0,245,155,.10)!important}.pt-optc-row.pt-row-selected{background:rgba(56,189,248,.14)!important;box-shadow:inset 3px 0 0 #00f59b}
.pt-optc-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:8px;background:#0b1310;border:1.5px solid #1e332b;border-radius:10px;padding:10px 14px;margin-bottom:10px}
.pt-optc-search{flex:1;min-width:210px;margin:0!important;padding:7px 12px!important;background:#13201b!important;border:1px solid #00f59b!important;color:#f0fdf4!important;border-radius:7px!important;font-size:13px!important}
#ptGlobalCtxMenu{display:none;position:fixed;z-index:28000;background:#13201b;border:1.5px solid #00f59b;border-radius:10px;min-width:225px;box-shadow:0 16px 38px rgba(0,0,0,.94);padding:6px 0}
#ptGlobalCtxMenu button{width:100%;background:transparent;border:none;color:#f0fdf4;padding:9px 14px;text-align:left;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:8px}
#ptGlobalCtxMenu button:hover{background:rgba(0,245,155,.16);color:#00f59b}
</style>
<div id="ptGlobalCtxMenu"></div>
<div id="ptRecordPopupOverlay" style="display:none;position:fixed;inset:0;background:rgba(4,12,9,.88);z-index:27500;align-items:center;justify-content:center;padding:16px;">
  <div style="background:#13201b;border:2px solid #00f59b;border-radius:14px;width:100%;max-width:640px;max-height:90vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,.94);">
    <div style="padding:14px 18px;background:#0f1a15;border-bottom:1px solid #1e332b;display:flex;justify-content:space-between;align-items:center;gap:10px;">
      <div>
        <h3 id="ptPopupTitle" style="margin:0;color:#00f59b;font-size:18px;">Record Details</h3>
        <small id="ptPopupSubtitle" style="color:#9eb3aa;font-size:12px;"></small>
      </div>
      <button type="button" onclick="closePtRecordPopup()" style="background:#dc2626;border:1.5px solid #fca5a5;color:#fff;width:32px;height:32px;padding:0;display:inline-flex;align-items:center;justify-content:center;line-height:1;border-radius:7px;font-weight:800;cursor:pointer;">X</button>
    </div>
    <div id="ptPopupScrollBody" style="padding:16px 18px;overflow-y:auto;max-height:330px;color:#f0fdf4;font-size:14px;line-height:1.65;border-bottom:1px solid #1e332b;"></div>
    <div id="ptPopupInlineFormSlot" style="display:none;padding:14px 18px;background:#0b1310;border-bottom:1px solid #1e332b;"></div>
    <div id="ptPopupFooterBtns" style="padding:12px 18px;background:#0f1a15;display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;"></div>
  </div>
</div>
<script>
window.PT_IS_ADMIN = <?= $ptIsAdminUser ? "true" : "false" ?>;
window.PT_ACTIVE_RECORD = null;
function ptFilterTable(tid,qStr){var t=document.getElementById(tid);if(!t)return;var q=(qStr||"").toLowerCase().trim();t.querySelectorAll("tr.pt-optc-row").forEach(function(tr){tr.style.display=(!q||(tr.textContent||"").toLowerCase().indexOf(q)!==-1)?"":"none";});}
function ptToggleSelectAll(tid,chk){var t=document.getElementById(tid);if(!t)return;t.querySelectorAll("tr.pt-optc-row").forEach(function(tr){if(tr.style.display==="none")return;var c=tr.querySelector("input.pt-row-chk");if(c){c.checked=chk;tr.classList.toggle("pt-row-selected",chk);}});ptUpdateSelectionCount(tid);}
function ptUpdateSelectionCount(tid){var t=document.getElementById(tid);if(!t)return;var n=0;t.querySelectorAll("tr.pt-optc-row").forEach(function(tr){var c=tr.querySelector("input.pt-row-chk"),on=!!(c&&c.checked);tr.classList.toggle("pt-row-selected",on);if(on)n++;});var b=document.getElementById(tid+"_selBadge");if(b)b.textContent=n+" Selected";}
function ptGetSelectedIds(tid){var t=document.getElementById(tid);if(!t)return[];var a=[];t.querySelectorAll("tr.pt-optc-row input.pt-row-chk:checked").forEach(function(c){if(c.value)a.push(c.value);});return a;}
function ptOpenContextMenu(ev,rec,acts){ev.preventDefault();ev.stopPropagation();window.PT_ACTIVE_RECORD=rec;var m=document.getElementById("ptGlobalCtxMenu");if(!m)return;m.innerHTML="";acts.forEach(function(a){if(a.adminOnly&&!window.PT_IS_ADMIN)return;var b=document.createElement("button");b.type="button";if(a.color)b.style.color=a.color;b.innerHTML=a.label;b.onclick=function(){m.style.display="none";a.handler(rec);};m.appendChild(b);});m.style.display="block";m.style.left=Math.min(ev.clientX,window.innerWidth-240)+"px";m.style.top=Math.min(ev.clientY,window.innerHeight-(acts.length*38+20))+"px";}
document.addEventListener("click",function(){var m=document.getElementById("ptGlobalCtxMenu");if(m)m.style.display="none";});
function openPtRecordPopup(title,sub,html,acts,formHtml){document.getElementById("ptPopupTitle").textContent=title||"Record Details";document.getElementById("ptPopupSubtitle").textContent=sub||"";document.getElementById("ptPopupScrollBody").innerHTML=html||"";var fs=document.getElementById("ptPopupInlineFormSlot");if(formHtml&&window.PT_IS_ADMIN){fs.innerHTML=formHtml;fs.style.display="block";}else{fs.innerHTML="";fs.style.display="none";}var ft=document.getElementById("ptPopupFooterBtns");ft.innerHTML="";var lg=document.createElement("div");lg.style.cssText="display:flex;flex-wrap:wrap;gap:8px;";(acts||[]).forEach(function(a){if(a.adminOnly&&!window.PT_IS_ADMIN)return;var b=document.createElement("button");b.type="button";b.className=a.cls||"btn";b.style.cssText="margin:0;padding:7px 13px;font-size:12.5px;"+(a.style||"");b.innerHTML=a.label;b.onclick=a.handler;lg.appendChild(b);});var cb=document.createElement("button");cb.type="button";cb.className="btn btn-edit";cb.style.cssText="margin:0;padding:7px 14px;font-size:12.5px;";cb.textContent="Close";cb.onclick=closePtRecordPopup;ft.appendChild(lg);ft.appendChild(cb);document.getElementById("ptRecordPopupOverlay").style.display="flex";}
function closePtRecordPopup(){document.getElementById("ptRecordPopupOverlay").style.display="none";}
</script>