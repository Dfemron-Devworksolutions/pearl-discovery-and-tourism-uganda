
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>System Mail Center - Pearl Discovery and Tourism Uganda</title>
<link rel="stylesheet" href="style.css?v=20261220">
<style>
.mail-row-item{padding:13px 15px;border-bottom:1px solid #1e332b;border-left:3px solid transparent;transition:background .18s ease,border-left-color .18s ease,transform .15s ease;cursor:pointer}
.mail-row-item:hover{background:rgba(0,245,155,.11)!important;border-left-color:#00f59b!important;transform:translateX(3px)}
.mail-folder-scroll{max-height:460px;overflow-y:auto;padding-right:6px;scrollbar-width:thin;scrollbar-color:#00f59b #0b1310}
.mail-folder-scroll::-webkit-scrollbar{width:8px}
.mail-folder-scroll::-webkit-scrollbar-track{background:#0b1310;border-radius:6px}
.mail-folder-scroll::-webkit-scrollbar-thumb{background:#1e332b;border-radius:6px;border:1px solid #00f59b}
#mailContextMenu{display:none;position:fixed;z-index:26000;background:#13201b;border:1.5px solid #00f59b;border-radius:10px;min-width:220px;box-shadow:0 14px 36px rgba(0,0,0,.92);padding:6px 0}
#mailContextMenu button{width:100%;background:transparent;border:none;color:#f0fdf4;padding:9px 14px;text-align:left;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:8px}
#mailContextMenu button:hover{background:rgba(0,245,155,.16);color:#00f59b}
</style>
</head>
<body>
<?php include "navbar.php"; ?>
<div class="container" style="max-width:1160px;">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
    <div>
      <h2 style="margin:0;">&#9993; System Mail &amp; Departmental Communications</h2>
      <p style="margin:4px 0 0;color:var(--text-muted);font-size:13.5px;">Double-click or Right-click any message for the Mail Manager Popup &amp; Quick Actions.</p>
    </div>
    <span style="padding:6px 14px;border-radius:20px;font-size:12.5px;font-weight:700;background:rgba(0,245,155,.12);color:var(--accent-neon);">
      <?= $isMailCrudManager ? "Full Mail CRUD Active (" . strtoupper($role) . ")" : ($canCompose ? "Client Mail: Compose, Send & Reply-One Only" : "Read-Only Inbox") ?>
    </span>
  </div>
  <?php if ($flash): ?><div class="alert <?= strpos($flash, "Error") === 0 ? "error" : "" ?>"><?= $flash ?></div><?php endif; ?>
  <?php if ($canCompose): ?>
  <div class="card" style="margin-bottom:20px;border:1px solid var(--accent-neon);">
    <h3 style="margin-top:0;color:var(--accent-neon);">Compose / Reply System Mail</h3>
    <form method="POST">
      <input type="hidden" name="parent_mail_id" id="mailParentId" value="">
      <input type="hidden" name="draft_id" id="mailDraftId" value="">
      <div style="margin-bottom:10px;">
        <label style="font-size:12.5px;color:#38bdf8;">&#128269; Quick Search Receiver:</label>
        <div style="display:flex;gap:8px;">
          <input type="text" id="mailReceiverSearchInput" oninput="refreshMailReceiverOptions()" placeholder="Filter departments, directors, admins, staff, or users..." style="flex:1;margin:0;padding:8px 12px;">
          <button type="button" class="btn btn-edit" onclick="refreshMailReceiverOptions()" style="margin:0;padding:8px 16px;">Search</button>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;">
        <div><label>Send To Type *</label><select name="recipient_type" id="mailRecTypeSelect" onchange="refreshMailReceiverOptions()"><option value="department">Company Department</option><option value="user">Specific System User / Staff / Admin</option></select></div>
        <div><label>Select Receiver *</label><select name="recipient_value" id="unifiedReceiverSelect" required><?php foreach ($departments as $dName): ?><option value="<?= htmlspecialchars($dName) ?>"><?= htmlspecialchars($dName) ?></option><?php endforeach; ?></select></div>
      </div>
      <label>Subject *</label><input type="text" name="subject" id="mailSubjectInput" required placeholder="Enter mail subject...">
      <label>Message Body *</label><textarea name="body" id="mailBodyInput" rows="3" required placeholder="Type your message..."></textarea>
      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:4px;">
        <button type="submit" name="send_system_mail" class="btn" style="margin:0;">&#9993; Send Mail</button>
        <button type="submit" name="save_mail_draft" formnovalidate class="btn btn-edit" style="margin:0;border-color:#38bdf8;color:#38bdf8;">&#128221; Save to Drafts</button>
      </div>
    </form>
  </div>
  <?php endif; ?>
  <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;width:100%;margin-bottom:14px;">
    <button type="button" id="tabInboxFolderBtn" class="btn" onclick="switchMailFolderTab('inbox')" style="width:100%;height:44px;margin:0;font-weight:800;display:flex;align-items:center;justify-content:center;">&#128229; Inbox (<?= count($inboxMails) ?><?= $unreadInboxCount > 0 ? " &bull; " . $unreadInboxCount . " Unread" : "" ?>)</button>
    <button type="button" id="tabSentFolderBtn" class="btn btn-edit" onclick="switchMailFolderTab('sent')" style="width:100%;height:44px;margin:0;font-weight:800;display:flex;align-items:center;justify-content:center;">&#128228; Sent Mail (<?= count($sentMails) ?>)</button>
    <button type="button" id="tabDraftsFolderBtn" class="btn btn-edit" onclick="switchMailFolderTab('drafts')" style="width:100%;height:44px;margin:0;font-weight:800;display:flex;align-items:center;justify-content:center;">&#128221; Drafts (<?= count($draftMails) ?>)</button>
  </div>
  <div id="mailInboxBox" class="card" style="border-left:4px solid var(--accent-neon);">
    <h3 style="margin:0 0 10px;color:var(--accent-neon);">&#128229; Inbox (<?= count($inboxMails) ?>)</h3>
    <?php if (empty($inboxMails)): ?><p style="color:var(--text-muted);margin:0;">Your Inbox is empty.</p><?php else: ?>
    <div class="mail-folder-scroll">
      <?php foreach ($inboxMails as $m): $mJson = htmlspecialchars(json_encode($m, JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, "UTF-8"); ?>
      <div class="mail-row-item" ondblclick='openMailManagerModal(<?= $mJson ?>, "inbox")' oncontextmenu='openMailContextMenu(event, <?= $mJson ?>, "inbox")' style="background:<?= (int)$m["is_read"] === 0 ? "rgba(0,245,155,.07)" : "transparent" ?>;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;"><strong style="color:var(--accent-neon);font-size:15px;"><?= (int)$m["is_pinned"] === 1 ? "&#128204; " : "" ?><?= (int)$m["is_favorite"] === 1 ? "&#11088; " : "" ?><?= (int)$m["is_read"] === 0 ? "&#128309; " : "" ?><?= htmlspecialchars($m["subject"]) ?></strong><small style="color:#94a3b8;"><?= htmlspecialchars($m["created_at"]) ?></small></div>
        <div style="font-size:12px;color:#ffb703;margin:3px 0 6px;">From: <strong><?= htmlspecialchars($m["sender_name"]) ?></strong> (<?= strtoupper(htmlspecialchars($m["sender_role"])) ?>) &rarr; To <?= htmlspecialchars(ucfirst($m["recipient_type"])) ?>: <strong><?= htmlspecialchars($m["recipient_value"]) ?></strong></div>
        <div style="color:#f0fdf4;font-size:14px;line-height:1.5;white-space:pre-wrap;"><?= htmlspecialchars($m["body"]) ?></div>
        <div style="display:flex;gap:14px;margin-top:8px;font-size:12px;" onclick="event.stopPropagation()">
          <a href="javascript:void(0)" onclick='openMailManagerModal(<?= $mJson ?>, "inbox")' style="color:#00f59b;font-weight:700;">&#128214; Open Popup</a>
          <?php if ($canCompose): ?><?php if (!$isMailCrudManager && !empty($m["user_already_replied"])): ?><span style="color:#94a3b8;">&#10003; Replied (1/1)</span><?php else: ?><a href="javascript:void(0)" onclick='replyToSystemMail(<?= $mJson ?>)' style="color:#38bdf8;font-weight:700;">&#8617; Reply</a><?php endif; ?><?php endif; ?>
          <?php if ($isMailCrudManager): ?><a href="mail_center.php?mail_crud_action=delete&id=<?= (int)$m["mail_id"] ?>" onclick="return confirm('Delete mail?')" style="color:#f87171;font-weight:700;">&#128465; Delete</a><?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
<script>
window.IS_MAIL_CRUD_MANAGER = <?= $isMailCrudManager ? "true" : "false" ?>; window.ACTIVE_CONTEXT_MAIL = null; window.ACTIVE_MODAL_MAIL = null;
async function refreshMailReceiverOptions(){var ts=document.getElementById("mailRecTypeSelect"),rs=document.getElementById("unifiedReceiverSelect"),qi=document.getElementById("mailReceiverSearchInput");if(!ts||!rs)return;var m=ts.value,q=(qi?qi.value:"").trim();try{var r=await fetch("directory_api.php?q="+encodeURIComponent(q)+"&limit=80"),d=await r.json();rs.innerHTML="";if(m==="department"){(d.departments||[]).forEach(function(x){var o=document.createElement("option");o.value=x;o.textContent=x;rs.appendChild(o);});}else{(d.users||[]).forEach(function(u){var o=document.createElement("option");o.value=u.val;o.textContent=u.label;rs.appendChild(o);});}}catch(e){}}
function switchMailFolderTab(f){var i=document.getElementById("mailInboxBox"),s=document.getElementById("mailSentBox"),d=document.getElementById("mailDraftsBox"),ib=document.getElementById("tabInboxFolderBtn"),sb=document.getElementById("tabSentFolderBtn"),db=document.getElementById("tabDraftsFolderBtn");if(!i||!s)return;i.style.display=(f==="inbox")?"block":"none";s.style.display=(f==="sent")?"block":"none";if(d)d.style.display=(f==="drafts")?"block":"none";ib.className=(f==="inbox")?"btn":"btn btn-edit";sb.className=(f==="sent")?"btn":"btn btn-edit";if(db)db.className=(f==="drafts")?"btn":"btn btn-edit";}
async function replyToSystemMail(m){if(!m)return;if(!window.IS_MAIL_CRUD_MANAGER&&m.user_already_replied){alert("Client accounts are limited to one reply per message thread.");return;}var p=document.getElementById("mailParentId");if(p)p.value=m.mail_id||"";var ts=document.getElementById("mailRecTypeSelect");if(ts){ts.value="user";await refreshMailReceiverOptions();}var rs=document.getElementById("unifiedReceiverSelect");if(rs&&m.sender_name){var opt=Array.from(rs.options).find(o=>o.textContent.toLowerCase().indexOf(m.sender_name.toLowerCase())!==-1);if(opt)rs.value=opt.value;}var sj=document.getElementById("mailSubjectInput");if(sj){sj.value=(m.subject||"").startsWith("RE:")?m.subject:("RE: "+(m.subject||""));sj.scrollIntoView({behavior:"smooth",block:"center"});}}
async function loadDraftIntoComposer(dr){var did=document.getElementById("mailDraftId");if(did)did.value=dr.draft_id||"";var ts=document.getElementById("mailRecTypeSelect");if(ts&&dr.recipient_type){ts.value=dr.recipient_type;await refreshMailReceiverOptions();}var rs=document.getElementById("unifiedReceiverSelect");if(rs&&dr.recipient_value)rs.value=dr.recipient_value;var sj=document.getElementById("mailSubjectInput");if(sj)sj.value=dr.subject||"";var bd=document.getElementById("mailBodyInput");if(bd)bd.value=dr.body||"";if(sj)sj.scrollIntoView({behavior:"smooth",block:"center"});}
function openMailContextMenu(ev,m,f){ev.preventDefault();ev.stopPropagation();window.ACTIVE_CONTEXT_MAIL=Object.assign({},m,{_folder:f});var menu=document.getElementById("mailContextMenu");if(!menu)return;var rb=document.getElementById("ctxMailReplyBtn");if(rb)rb.style.display=(f==="inbox"&&(window.IS_MAIL_CRUD_MANAGER||!m.user_already_replied))?"flex":"none";menu.style.display="block";menu.style.left=Math.min(ev.clientX,window.innerWidth-235)+"px";menu.style.top=Math.min(ev.clientY,window.innerHeight-250)+"px";}
document.addEventListener("click",function(){var menu=document.getElementById("mailContextMenu");if(menu)menu.style.display="none";});
function openMailManagerModal(m,f,ed){window.ACTIVE_MODAL_MAIL=Object.assign({},m,{_folder:f});document.getElementById("mmModalSubjectTitle").textContent=m.subject||"System Mail";document.getElementById("mmModalMetaLine").textContent="Mail #"+m.mail_id+" | From: "+m.sender_name+" ("+(m.sender_role||"").toUpperCase()+") -> To "+m.recipient_type+": "+m.recipient_value;document.getElementById("mmModalBodyScroll").textContent=m.body||"";var rb=document.getElementById("mmModalReplyBtn");if(rb)rb.style.display=(f==="inbox"&&(window.IS_MAIL_CRUD_MANAGER||!m.user_already_replied))?"inline-block":"none";var ef=document.getElementById("mmModalEditForm");if(ef){document.getElementById("mmEditMailIdInput").value=m.mail_id||"";document.getElementById("mmEditSubjectInput").value=m.subject||"";document.getElementById("mmEditBodyInput").value=m.body||"";ef.style.display=ed?"block":"none";}document.getElementById("mailManagerModalOverlay").style.display="flex";if(Number(m.is_read)===0&&f==="inbox")fetch("mail_center.php?mail_crud_action=mark_read&id="+encodeURIComponent(m.mail_id));}
function closeMailManagerModal(){document.getElementById("mailManagerModalOverlay").style.display="none";}function toggleMailModalEditForm(){var f=document.getElementById("mmModalEditForm");if(f)f.style.display=(f.style.display==="none")?"block":"none";}function replyFromMailManagerModal(){var m=window.ACTIVE_MODAL_MAIL;closeMailManagerModal();if(m)replyToSystemMail(m);}function runModalMailCrud(a){var m=window.ACTIVE_MODAL_MAIL;if(!m||!m.mail_id)return;if(a==="delete"&&!confirm("Permanently delete Mail #"+m.mail_id+"?"))return;window.location.href="mail_center.php?mail_crud_action="+encodeURIComponent(a)+"&id="+encodeURIComponent(m.mail_id);}
function ctxMailOpenPopup(){if(window.ACTIVE_CONTEXT_MAIL)openMailManagerModal(window.ACTIVE_CONTEXT_MAIL,window.ACTIVE_CONTEXT_MAIL._folder,false);}function ctxMailReply(){if(window.ACTIVE_CONTEXT_MAIL)replyToSystemMail(window.ACTIVE_CONTEXT_MAIL);}function ctxMailEdit(){if(window.ACTIVE_CONTEXT_MAIL)openMailManagerModal(window.ACTIVE_CONTEXT_MAIL,window.ACTIVE_CONTEXT_MAIL._folder,true);}function ctxMailPin(){if(window.ACTIVE_CONTEXT_MAIL)window.location.href="mail_center.php?mail_crud_action=toggle_pin&id="+window.ACTIVE_CONTEXT_MAIL.mail_id;}function ctxMailFav(){if(window.ACTIVE_CONTEXT_MAIL)window.location.href="mail_center.php?mail_crud_action=toggle_fav&id="+window.ACTIVE_CONTEXT_MAIL.mail_id;}function ctxMailToggleRead(){if(window.ACTIVE_CONTEXT_MAIL)window.location.href="mail_center.php?mail_crud_action=toggle_read&id="+window.ACTIVE_CONTEXT_MAIL.mail_id;}function ctxMailDelete(){if(window.ACTIVE_CONTEXT_MAIL&&confirm("Delete Mail #"+window.ACTIVE_CONTEXT_MAIL.mail_id+"?"))window.location.href="mail_center.php?mail_crud_action=delete&id="+window.ACTIVE_CONTEXT_MAIL.mail_id;}
</script>
<?php include "footer.php"; ?>
</body></html>
