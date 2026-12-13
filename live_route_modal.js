document.addEventListener(
  "click",
  function (e) {
    const btn = e.target.closest(
      "#googleMapsExternalBtn, [data-live-google-map]",
    );
    if (btn) {
      e.preventDefault();
      e.stopPropagation();
      window.openLiveSafariModal();
    }
  },
  true,
);

function calcAerialKm(lat1, lon1, lat2, lon2) {
  const R = 6371;
  const dLat = ((lat2 - lat1) * Math.PI) / 180;
  const dLon = ((lon2 - lon1) * Math.PI) / 180;
  const a =
    Math.sin(dLat / 2) * Math.sin(dLat / 2) +
    Math.cos((lat1 * Math.PI) / 180) *
      Math.cos((lat2 * Math.PI) / 180) *
      Math.sin(dLon / 2) *
      Math.sin(dLon / 2);
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function formatDurationHrs(hoursFloat) {
  const totalMins = Math.round(hoursFloat * 60);
  const hrs = Math.floor(totalMins / 60);
  const mins = totalMins % 60;
  if (hrs === 0) return mins + " mins";
  return hrs + " hr " + (mins > 0 ? mins + " mins" : "");
}

let lastComputedRouteData = null;
let currentModalPoints = [];

function buildGoogleMapEmbedUrl(points, mapType, travelMode) {
  const origin = points[0].lat.toFixed(6) + "," + points[0].lng.toFixed(6);
  const destStops = points
    .slice(1)
    .map((p) => p.lat.toFixed(6) + "," + p.lng.toFixed(6));
  const daddr = destStops.join("+to:");

  const tParam = mapType === "satellite" ? "h" : mapType === "topo" ? "p" : "m";
  const dirflg =
    travelMode === "foot" ? "w" : travelMode === "cycle" ? "b" : "d";

  const host = ["maps", "google", "com"].join(".");
  return (
    "https://" +
    host +
    "/maps?saddr=" +
    encodeURIComponent(origin) +
    "&daddr=" +
    daddr +
    "&t=" +
    tParam +
    "&dirflg=" +
    dirflg +
    "&output=embed"
  );
}

window.openLiveSafariModal = async function () {
  let points = [];
  if (
    Array.isArray(window.ptActiveRoutePins) &&
    window.ptActiveRoutePins.length >= 2
  ) {
    points = sourcePins.map((p, idx) => ({
      name: p.name || "Site " + (idx + 1),
      lat: parseFloat(p.lat),
      lng: parseFloat(p.lng),
    }));
  }
  currentModalPoints = points;

  let modal = document.getElementById("inAppMapModal");
  if (!modal) {
    modal = document.createElement("div");
    modal.id = "inAppMapModal";
    modal.style.cssText =
      "display:flex; position:fixed; inset:0; background:rgba(4,10,8,0.96); z-index:999999; align-items:center; justify-content:center; padding:12px;";
    modal.innerHTML = `
            <div style="background:#13201b; border:1px solid #00f59b; border-radius:12px; width:100%; max-width:1280px; max-height:94vh; display:flex; flex-direction:column; overflow:hidden;">
                <div style="display:flex; justify-content:space-between; align-items:center; padding:10px 16px; background:#0b1310; border-bottom:1px solid #243b32; flex-wrap:wrap; gap:10px;">
                    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                        <button type="button" id="closeInAppMapBtn" class="btn btn-danger" style="padding:6px 12px; margin:0;">&times; Close Window</button>
                        <strong style="color:#00f59b; font-size:15px;">&#128506; Mapped Routes with Their Calculated Distances and Time</strong>
                    </div>
                    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                        <select id="inAppTravelModeFilter" style="margin:0; padding:5px 9px; font-size:12.5px; background:#13201b; color:#00f59b; border:1px solid #00f59b; border-radius:6px;">
                            <option value="all">Mode: All (Car, Cycle &amp; Foot)</option>
                            <option value="car">Mode: By Car (4x4 Safari)</option>
                            <option value="cycle">Mode: By Cycle</option>
                            <option value="foot">Mode: By Foot (Trekking)</option>
                        </select>
                        <select id="inAppTileLayer" style="margin:0; padding:5px 9px; font-size:12.5px; background:#13201b; color:#f0fdf4; border:1px solid #00f59b; border-radius:6px;">
                            <option value="satellite">Map View: Google Satellite + Hybrid Roads</option>
                            <option value="streets">Map View: Google Road Map</option>
                            <option value="topo">Map View: Google Terrain &amp; Topography</option>
                        </select>
                    </div>
                </div>

                <div id="routeSummaryKpis" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:8px; padding:10px 14px; background:#0e1915; border-bottom:1px solid #243b32; font-size:12.5px;"></div>

                <div style="display:grid; grid-template-columns:1.45fr 1fr; flex:1; overflow-y:auto;" id="modalSplitBody">
                    <div style="padding:10px; background:#0e1915; display:flex; flex-direction:column;">
                        <iframe id="inAppLiveGoogleFrame" src="about:blank" style="width:100%; height:470px; min-height:470px; border:1px solid #00f59b; border-radius:8px; background:#e5e3df;" allowfullscreen loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>
                    <div style="overflow-y:auto; padding:12px; background:#0b1310; border-left:1px solid #243b32;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                            <h4 style="margin:0; color:#ffb703; font-size:13.5px;">&#128205; Segment-by-Segment Route Breakdown</h4>
                            <span id="mappedSitesBadge" style="background:#13201b; color:#00f59b; border:1px solid #00f59b; padding:2px 8px; border-radius:12px; font-size:11px;"></span>
                        </div>
                        <div id="routeLegsBreakdown" style="font-size:12px; color:#e2f1ec;"></div>
                    </div>
                </div>
            </div>`;
    document.body.appendChild(modal);

    if (window.innerWidth < 780) {
      document.getElementById("modalSplitBody").style.gridTemplateColumns =
        "1fr";
    }

    document.getElementById("closeInAppMapBtn").onclick = function () {
      modal.style.display = "none";
      document.getElementById("inAppLiveGoogleFrame").src = "about:blank";
    };

    document.getElementById("inAppTravelModeFilter").onchange = function () {
      if (lastComputedRouteData)
        window.renderRouteSummaryAndTable(lastComputedRouteData);
          if (points.length < 2) {
        currentModalPoints = [];
        lastComputedRouteData = null;
        document.getElementById('mappedSitesBadge').textContent = '0 Mapped Sites';
        const alertHtml = '<div style="padding:28px 20px; text-align:center; color:#ffb703; background:#13201b; border:1px dashed #ffb703; border-radius:10px; margin:auto; max-width:460px; line-height:1.65; font-size:14px;">' +
            '<strong style="font-size:16px; display:block; margin-bottom:8px;">&#9888; No Mapped Sites or Routes Yet</strong>' +
            'First use the mapping window to map your favorite sites/route of travel to view more details in this window.' +
            '</div>';

        document.getElementById('routeSummaryKpis').innerHTML =
            '<div style="grid-column:1/-1; color:#ffb703; text-align:center; padding:6px; font-weight:600;">&#9888; First use the mapping window to map your favorite sites/route of travel to view more details in this window.</div>';

        const frame = document.getElementById('inAppLiveGoogleFrame');
        if (frame) {
            frame.style.display = 'none';
            frame.src = 'about:blank';
        }

        let leftNotice = document.getElementById('inAppLeftEmptyNotice');
        if (!leftNotice && frame && frame.parentElement) {
            leftNotice = document.createElement('div');
            leftNotice.id = 'inAppLeftEmptyNotice';
            leftNotice.style.cssText = 'display:flex; align-items:flex-start; justify-content:center; height:470px; background:#0b1310; border:1px solid #243b32; border-radius:8px; padding:48px 16px 16px;';
            frame.parentElement.appendChild(leftNotice);
        }
        if (leftNotice) {
            leftNotice.style.display = 'flex';
            leftNotice.innerHTML = alertHtml;
        }

        document.getElementById('routeLegsBreakdown').innerHTML = alertHtml;
        return;
    }

    const activeFrame = document.getElementById('inAppLiveGoogleFrame');
    if (activeFrame) activeFrame.style.display = 'block';
    const existingNotice = document.getElementById('inAppLeftEmptyNotice');
    if (existingNotice) existingNotice.style.display = 'none';

    window.refreshLiveGoogleFrame();
    };

    document.getElementById("inAppTileLayer").onchange = function () {
          if (points.length < 2) {
        currentModalPoints = [];
        lastComputedRouteData = null;
        document.getElementById('mappedSitesBadge').textContent = '0 Mapped Sites';
        const alertHtml = '<div style="padding:28px 20px; text-align:center; color:#ffb703; background:#13201b; border:1px dashed #ffb703; border-radius:10px; margin:auto; max-width:460px; line-height:1.65; font-size:14px;">' +
            '<strong style="font-size:16px; display:block; margin-bottom:8px;">&#9888; No Mapped Sites or Routes Yet</strong>' +
            'First use the mapping window to map your favorite sites/route of travel to view more details in this window.' +
            '</div>';

        document.getElementById('routeSummaryKpis').innerHTML =
            '<div style="grid-column:1/-1; color:#ffb703; text-align:center; padding:6px; font-weight:600;">&#9888; First use the mapping window to map your favorite sites/route of travel to view more details in this window.</div>';

        const frame = document.getElementById('inAppLiveGoogleFrame');
        if (frame) {
            frame.style.display = 'none';
            frame.src = 'about:blank';
        }

        let leftNotice = document.getElementById('inAppLeftEmptyNotice');
        if (!leftNotice && frame && frame.parentElement) {
            leftNotice = document.createElement('div');
            leftNotice.id = 'inAppLeftEmptyNotice';
            leftNotice.style.cssText = 'display:flex; align-items:flex-start; justify-content:center; height:470px; background:#0b1310; border:1px solid #243b32; border-radius:8px; padding:48px 16px 16px;';
            frame.parentElement.appendChild(leftNotice);
        }
        if (leftNotice) {
            leftNotice.style.display = 'flex';
            leftNotice.innerHTML = alertHtml;
        }

        document.getElementById('routeLegsBreakdown').innerHTML = alertHtml;
        return;
    }

    const activeFrame = document.getElementById('inAppLiveGoogleFrame');
    if (activeFrame) activeFrame.style.display = 'block';
    const existingNotice = document.getElementById('inAppLeftEmptyNotice');
    if (existingNotice) existingNotice.style.display = 'none';

    window.refreshLiveGoogleFrame();
    };
  }

  modal.style.display = "flex";
  document.getElementById("mappedSitesBadge").textContent =
    points.length + " Mapped Sites";
      if (points.length < 2) {
        currentModalPoints = [];
        lastComputedRouteData = null;
        document.getElementById('mappedSitesBadge').textContent = '0 Mapped Sites';
        const alertHtml = '<div style="padding:28px 20px; text-align:center; color:#ffb703; background:#13201b; border:1px dashed #ffb703; border-radius:10px; margin:auto; max-width:460px; line-height:1.65; font-size:14px;">' +
            '<strong style="font-size:16px; display:block; margin-bottom:8px;">&#9888; No Mapped Sites or Routes Yet</strong>' +
            'First use the mapping window to map your favorite sites/route of travel to view more details in this window.' +
            '</div>';

        document.getElementById('routeSummaryKpis').innerHTML =
            '<div style="grid-column:1/-1; color:#ffb703; text-align:center; padding:6px; font-weight:600;">&#9888; First use the mapping window to map your favorite sites/route of travel to view more details in this window.</div>';

        const frame = document.getElementById('inAppLiveGoogleFrame');
        if (frame) {
            frame.style.display = 'none';
            frame.src = 'about:blank';
        }

        let leftNotice = document.getElementById('inAppLeftEmptyNotice');
        if (!leftNotice && frame && frame.parentElement) {
            leftNotice = document.createElement('div');
            leftNotice.id = 'inAppLeftEmptyNotice';
            leftNotice.style.cssText = 'display:flex; align-items:flex-start; justify-content:center; height:470px; background:#0b1310; border:1px solid #243b32; border-radius:8px; padding:48px 16px 16px;';
            frame.parentElement.appendChild(leftNotice);
        }
        if (leftNotice) {
            leftNotice.style.display = 'flex';
            leftNotice.innerHTML = alertHtml;
        }

        document.getElementById('routeLegsBreakdown').innerHTML = alertHtml;
        return;
    }

    const activeFrame = document.getElementById('inAppLiveGoogleFrame');
    if (activeFrame) activeFrame.style.display = 'block';
    const existingNotice = document.getElementById('inAppLeftEmptyNotice');
    if (existingNotice) existingNotice.style.display = 'none';

    window.refreshLiveGoogleFrame();

  function buildRouteMetrics(osrmRoute) {
    let totalAerialKm = 0,
      totalRoadKm = 0,
      totalCarHrs = 0;
    const legs = [];
    for (let i = 0; i < points.length - 1; i++) {
      const pA = points[i],
        pB = points[i + 1];
      const aerialKm = calcAerialKm(pA.lat, pA.lng, pB.lat, pB.lng);
      const legObj =
        osrmRoute && osrmRoute.legs && osrmRoute.legs[i]
          ? osrmRoute.legs[i]
          : null;
      const roadKm = legObj ? legObj.distance / 1000 : aerialKm * 1.28;
      const carHrs = legObj ? legObj.duration / 3600 : roadKm / 55;

      totalAerialKm += aerialKm;
      totalRoadKm += roadKm;
      totalCarHrs += carHrs;

      legs.push({
        index: i + 1,
        fromName: pA.name,
        toName: pB.name,
        aerialKm,
        roadKm,
        carHrs,
        cycleHrs: roadKm / 16,
        footHrs: roadKm / 4.8,
      });
    }
    return {
      totalAerialKm,
      totalRoadKm,
      totalCarHrs,
      totalCycleHrs: totalRoadKm / 16,
      totalFootHrs: totalRoadKm / 4.8,
      legs,
    };
  }

  lastComputedRouteData = buildRouteMetrics(null);
  window.renderRouteSummaryAndTable(lastComputedRouteData);

  try {
    const coordStr = points
      .map((p) => p.lng.toFixed(6) + "," + p.lat.toFixed(6))
      .join(";");
    const osrmHost = ["router", "project-osrm", "org"].join(".");
    const resp = await fetch(
      "https://" +
        osrmHost +
        "/route/v1/driving/" +
        coordStr +
        "?overview=false&steps=false",
    );
    if (resp.ok) {
      const osrmData = await resp.json();
      const osrmRoute =
        osrmData && osrmData.routes && osrmData.routes[0]
          ? osrmData.routes[0]
          : null;
      if (osrmRoute) {
        lastComputedRouteData = buildRouteMetrics(osrmRoute);
        window.renderRouteSummaryAndTable(lastComputedRouteData);
      }
    }
  } catch (e) {}
};

window.refreshLiveGoogleFrame = function () {
  const frame = document.getElementById("inAppLiveGoogleFrame");
  if (!frame || currentModalPoints.length < 2) return;
  const mapType =
    (document.getElementById("inAppTileLayer") || {}).value || "satellite";
  const travelMode =
    (document.getElementById("inAppTravelModeFilter") || {}).value || "all";
  frame.src = buildGoogleMapEmbedUrl(currentModalPoints, mapType, travelMode);
};

window.renderRouteSummaryAndTable = function (data) {
  const modeFilter =
    (document.getElementById("inAppTravelModeFilter") || {}).value || "all";
  let modeKpiHtml = "";
  if (modeFilter === "car") {
    modeKpiHtml = `<div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #38bdf8;"><span style="color:#94a3b8; display:block;">&#128665; Total Tour Time (By Car)</span><strong style="color:#38bdf8; font-size:15px;">${formatDurationHrs(data.totalCarHrs)}</strong></div>`;
  } else if (modeFilter === "cycle") {
    modeKpiHtml = `<div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #a78bfa;"><span style="color:#94a3b8; display:block;">&#128690; Total Tour Time (By Cycle)</span><strong style="color:#a78bfa; font-size:15px;">${formatDurationHrs(data.totalCycleHrs)}</strong></div>`;
  } else if (modeFilter === "foot") {
    modeKpiHtml = `<div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #f472b6;"><span style="color:#94a3b8; display:block;">&#128694; Total Tour Time (By Foot)</span><strong style="color:#f472b6; font-size:15px;">${formatDurationHrs(data.totalFootHrs)}</strong></div>`;
  } else {
    modeKpiHtml = `<div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #38bdf8;"><span style="color:#94a3b8; display:block;">&#128665; Total Tour Time (By Car)</span><strong style="color:#f0fdf4; font-size:14px;">${formatDurationHrs(data.totalCarHrs)}</strong></div><div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #a78bfa;"><span style="color:#94a3b8; display:block;">&#128690; By Cycle / &#128694; By Foot</span><strong style="color:#f0fdf4; font-size:13px;">${formatDurationHrs(data.totalCycleHrs)} / ${formatDurationHrs(data.totalFootHrs)}</strong></div>`;
  }

  document.getElementById("routeSummaryKpis").innerHTML = `
        <div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #ffb703;"><span style="color:#94a3b8; display:block;">Total Aerial Distance</span><strong style="color:#ffb703; font-size:15px;">${data.totalAerialKm.toFixed(1)} km</strong></div>
        <div style="background:#13201b; padding:8px 10px; border-radius:6px; border-left:3px solid #00f59b;"><span style="color:#94a3b8; display:block;">Total Actual Road Distance</span><strong style="color:#00f59b; font-size:15px;">${data.totalRoadKm.toFixed(1)} km</strong></div>
        ${modeKpiHtml}`;

  let legsHtml =
    '<table style="width:100%; border-collapse:collapse; font-size:11.5px;"><tr style="border-bottom:1px solid #243b32; color:#94a3b8; text-align:left;"><th style="padding:5px;">Segment</th><th style="padding:5px;">Aerial</th><th style="padding:5px;">Road</th><th style="padding:5px;">Travel Time</th></tr>';
  data.legs.forEach((leg) => {
    let timeCell =
      modeFilter === "car"
        ? `&#128665; <strong style="color:#38bdf8;">${formatDurationHrs(leg.carHrs)}</strong>`
        : modeFilter === "cycle"
          ? `&#128690; <strong style="color:#a78bfa;">${formatDurationHrs(leg.cycleHrs)}</strong>`
          : modeFilter === "foot"
            ? `&#128694; <strong style="color:#f472b6;">${formatDurationHrs(leg.footHrs)}</strong>`
            : `&#128665; <strong>${formatDurationHrs(leg.carHrs)}</strong><br>&#128690; ${formatDurationHrs(leg.cycleHrs)}<br>&#128694; ${formatDurationHrs(leg.footHrs)}`;
    legsHtml += `<tr style="border-bottom:1px solid #1c2e27;"><td style="padding:6px 5px;"><strong>${leg.index}.</strong> ${leg.fromName} &rarr; ${leg.toName}</td><td style="padding:6px 5px; color:#ffb703;">${leg.aerialKm.toFixed(1)} km</td><td style="padding:6px 5px; color:#00f59b;"><strong>${leg.roadKm.toFixed(1)} km</strong></td><td style="padding:6px 5px;">${timeCell}</td></tr>`;
  });
  document.getElementById("routeLegsBreakdown").innerHTML =
    legsHtml + "</table>";
};
