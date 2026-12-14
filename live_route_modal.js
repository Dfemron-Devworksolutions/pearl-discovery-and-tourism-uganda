document.addEventListener(
  "click",
  function (e) {
    if (e.target.closest("#inAppMapModal")) return;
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

// Add inside the modal top-left header bar right next to #closeInAppMapBtn:
// <button type="button" id="saveInAppRouteBtn" class="btn" style="padding:6px 12px; margin:0; background:#00f59b; color:#05140e; font-weight:bold;">&#128190; Save Route</button>
// <button type="button" id="printInAppRouteBtn" class="btn" style="padding:6px 12px; margin:0; background:#ffb703; color:#05140e; font-weight:bold;">&#128424; Print Route Map</button>

window.saveCurrentSafariRoute = async function () {
  if (!currentModalPoints || currentModalPoints.length < 2) {
    alert(
      "First use the mapping window to map your favorite sites/route of travel before saving.",
    );
    return;
  }
  const params = new URLSearchParams(window.location.search);
  const bookingId = parseInt(params.get("booking_id") || "0", 10);

  try {
    localStorage.setItem(
      "pt_confirmed_route",
      JSON.stringify(currentModalPoints),
    );
  } catch (e) {}

  try {
    const resp = await fetch("save_booking_route.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        booking_id: bookingId,
        points: currentModalPoints,
      }),
    });
    const res = await resp.json();
    alert(res.message || "Route saved successfully!");
  } catch (err) {
    alert("Route saved locally in your browser session!");
  }
};

window.printCurrentSafariRoute = function () {
  if (
    !currentModalPoints ||
    currentModalPoints.length < 2 ||
    !lastComputedRouteData
  ) {
    alert("First map at least 2 sites to print your route map.");
    return;
  }
  const win = window.open("", "_blank", "width=960,height=780");
  const legsRows = lastComputedRouteData.legs
    .map(
      (l) =>
        `<tr>
            <td style="padding:8px; border:1px solid #ccc;">${l.index}. ${l.fromName} &rarr; ${l.toName}</td>
            <td style="padding:8px; border:1px solid #ccc;">${l.aerialKm.toFixed(1)} km</td>
            <td style="padding:8px; border:1px solid #ccc;"><strong>${l.roadKm.toFixed(1)} km</strong></td>
            <td style="padding:8px; border:1px solid #ccc;">Car: ${formatDurationHrs(l.carHrs)} | Cycle: ${formatDurationHrs(l.cycleHrs)} | Foot: ${formatDurationHrs(l.footHrs)}</td>
        </tr>`,
    )
    .join("");

  win.document.write(`
        <html><head><title>Pearl Trails - Confirmed Safari Route Map</title></head>
        <body style="font-family:Arial,sans-serif; padding:24px; color:#111;">
            <h2 style="margin:0 0 4px; color:#0b5e3c;">Pearl Trails Tours &amp; Travel Uganda Ltd</h2>
            <p style="margin:0 0 16px; color:#555;">Official Confirmed Safari Route Plan &amp; Distance Summary (${currentModalPoints.length} Mapped Sites)</p>
            <div style="display:flex; gap:20px; margin-bottom:16px; background:#f4f8f6; padding:12px; border-radius:8px;">
                <div><strong>Total Aerial Distance:</strong> ${lastComputedRouteData.totalAerialKm.toFixed(1)} km</div>
                <div><strong>Total Road Distance:</strong> ${lastComputedRouteData.totalRoadKm.toFixed(1)} km</div>
                <div><strong>Est. Car Travel Time:</strong> ${formatDurationHrs(lastComputedRouteData.totalCarHrs)}</div>
            </div>
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <tr style="background:#0b5e3c; color:#fff;">
                    <th style="padding:8px; text-align:left;">Route Segment</th>
                    <th style="padding:8px;">Aerial</th>
                    <th style="padding:8px;">Road</th>
                    <th style="padding:8px;">Travel Time (Car / Cycle / Foot)</th>
                </tr>
                ${legsRows}
            </table>
            <p style="margin-top:24px; font-size:12px; color:#666;">Head Office: Nagojje Trading Center, Mukono-Kayunga Highway, Uganda &bull; Tel: +256 772 845 910</p>
            <script>window.onload = function(){ window.print(); };<\/script>
        </body></html>
    `);
  win.document.close();
};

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
  const sourcePins =
    Array.isArray(window.ptActiveRoutePins) &&
    window.ptActiveRoutePins.length >= 2
      ? window.ptActiveRoutePins
      : [];

  const points = sourcePins.map((p, idx) => ({
    name: p.name || "Site " + (idx + 1),
    lat: parseFloat(p.lat),
    lng: parseFloat(p.lng),
  }));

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
                    <div style="overflow-y:auto; padding:12px; background:#0b1310; border-left:1px solid #243b32; display:flex; flex-direction:column;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                            <h4 style="margin:0; color:#ffb703; font-size:13.5px;">&#128205; Segment-by-Segment Route Breakdown</h4>
                            <span id="mappedSitesBadge" style="background:#13201b; color:#00f59b; border:1px solid #00f59b; padding:2px 8px; border-radius:12px; font-size:11px;"></span>
                        </div>
                        <div id="routeLegsBreakdown" style="font-size:12px; color:#e2f1ec; flex:1; display:flex; flex-direction:column;"></div>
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

    document.getElementById("inAppTravelModeFilter").onchange = function (e) {
      e.stopPropagation();
      if (!currentModalPoints || currentModalPoints.length < 2) return;
      if (lastComputedRouteData)
        window.renderRouteSummaryAndTable(lastComputedRouteData);
      window.refreshLiveGoogleFrame();
    };

    document.getElementById("inAppTileLayer").onchange = function (e) {
      e.stopPropagation();
      if (!currentModalPoints || currentModalPoints.length < 2) return;
      window.refreshLiveGoogleFrame();
    };
  }

  modal.style.display = "flex";

  if (points.length < 2) {
    currentModalPoints = [];
    lastComputedRouteData = null;
    document.getElementById("mappedSitesBadge").textContent = "0 Mapped Sites";

    const alertBoxHtml =
      '<div style="padding:26px 20px; text-align:center; color:#ffb703; background:#13201b; border:1px dashed #ffb703; border-radius:10px; margin:auto; max-width:440px; line-height:1.65; font-size:14px;">' +
      '<strong style="font-size:16px; display:block; margin-bottom:8px;">&#9888; No Mapped Sites or Routes Yet</strong>' +
      "First use the mapping window to map your favorite sites/route of travel to view more details in this window." +
      "</div>";

    document.getElementById("routeSummaryKpis").innerHTML =
      '<div style="grid-column:1/-1; color:#ffb703; text-align:center; padding:6px; font-weight:600;">&#9888; First use the mapping window to map your favorite sites/route of travel to view more details in this window.</div>';

    const frame = document.getElementById("inAppLiveGoogleFrame");
    if (frame) {
      frame.style.display = "none";
      frame.src = "about:blank";
    }

    let leftNotice = document.getElementById("inAppLeftEmptyNotice");
    if (!leftNotice && frame && frame.parentElement) {
      leftNotice = document.createElement("div");
      leftNotice.id = "inAppLeftEmptyNotice";
      leftNotice.style.cssText =
        "display:flex; align-items:center; justify-content:center; height:470px; background:#0b1310; border:1px solid #243b32; border-radius:8px; padding:16px;";
      frame.parentElement.appendChild(leftNotice);
    }
    if (leftNotice) {
      leftNotice.style.display = "flex";
      leftNotice.innerHTML = alertBoxHtml;
    }

    const rightBox = document.getElementById("routeLegsBreakdown");
    rightBox.style.justifyContent = "center";
    rightBox.style.alignItems = "center";
    rightBox.style.minHeight = "420px";
    rightBox.innerHTML = alertBoxHtml;
    return;
  }

  currentModalPoints = points;
  const activeFrame = document.getElementById("inAppLiveGoogleFrame");
  if (activeFrame) activeFrame.style.display = "block";
  const existingNotice = document.getElementById("inAppLeftEmptyNotice");
  if (existingNotice) existingNotice.style.display = "none";

  const rightBox = document.getElementById("routeLegsBreakdown");
  rightBox.style.justifyContent = "flex-start";
  rightBox.style.alignItems = "stretch";
  rightBox.style.minHeight = "auto";

  document.getElementById("mappedSitesBadge").textContent =
    points.length + " Mapped Sites";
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
  if (!frame || !currentModalPoints || currentModalPoints.length < 2) return;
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
  let totalTimeCell =
    modeFilter === "car"
      ? `&#128665; <strong style="color:#38bdf8;">${formatDurationHrs(data.totalCarHrs)}</strong>`
      : modeFilter === "cycle"
        ? `&#128690; <strong style="color:#a78bfa;">${formatDurationHrs(data.totalCycleHrs)}</strong>`
        : modeFilter === "foot"
          ? `&#128694; <strong style="color:#f472b6;">${formatDurationHrs(data.totalFootHrs)}</strong>`
          : `&#128665; <strong>${formatDurationHrs(data.totalCarHrs)}</strong><br>&#128690; ${formatDurationHrs(data.totalCycleHrs)}<br>&#128694; ${formatDurationHrs(data.totalFootHrs)}`;

  legsHtml += `
        <tr style="background:#13201b; border-top:2px solid #00f59b; font-weight:bold;">
            <td style="padding:8px 5px; color:#00f59b;">TOTAL (${data.legs.length} Segments)</td>
            <td style="padding:8px 5px; color:#ffb703;">${data.totalAerialKm.toFixed(1)} km</td>
            <td style="padding:8px 5px; color:#00f59b;">${data.totalRoadKm.toFixed(1)} km</td>
            <td style="padding:8px 5px; color:#f0fdf4;">${totalTimeCell}</td>
        </tr>
    </table>`;

  document.getElementById("routeLegsBreakdown").innerHTML = legsHtml;

  const BOOKED_ROUTE_DESTINATIONS = {
    bwindi: {
      name: "Bwindi Impenetrable National Park (Buhoma)",
      lat: -0.9852,
      lng: 29.6156,
    },
    buhoma: { name: "Buhoma Lodge (Bwindi)", lat: -0.9852, lng: 29.6156 },
    murchison: {
      name: "Murchison Falls National Park (Paraa)",
      lat: 2.2756,
      lng: 31.5714,
    },
    paraa: {
      name: "Paraa Safari Lodge (Murchison Falls)",
      lat: 2.2756,
      lng: 31.5714,
    },
    "queen elizabeth": {
      name: "Queen Elizabeth National Park (Mweya)",
      lat: -0.1932,
      lng: 29.8986,
    },
    mweya: {
      name: "Mweya Safari Lodge (Queen Elizabeth)",
      lat: -0.1932,
      lng: 29.8986,
    },
    kibale: {
      name: "Kibale Forest National Park (Kanyanchu)",
      lat: 0.4866,
      lng: 30.3905,
    },
    "lake mburo": {
      name: "Lake Mburo National Park",
      lat: -0.6067,
      lng: 30.9469,
    },
    kidepo: {
      name: "Kidepo Valley National Park (Apoka)",
      lat: 3.8965,
      lng: 33.7885,
    },
    jinja: {
      name: "Source of the Nile (Jinja)",
      lat: 0.44786,
      lng: 33.20261,
    },
    sipi: { name: "Sipi Falls (Kapchorwa)", lat: 1.3364, lng: 34.3742 },
    bunyonyi: { name: "Lake Bunyonyi (Kabale)", lat: -1.2925, lng: 29.9142 },
    rwenzori: {
      name: "Rwenzori Mountains National Park",
      lat: 0.386,
      lng: 29.871,
    },
    ziwa: {
      name: "Ziwa Rhino Sanctuary (Nakasongola)",
      lat: 1.4742,
      lng: 32.0919,
    },
    semuliki: { name: "Semuliki National Park", lat: 0.84, lng: 30.16 },
    mgahinga: {
      name: "Mgahinga Gorilla National Park",
      lat: -1.3736,
      lng: 29.6275,
    },
    entebbe: {
      name: "Entebbe International Airport",
      lat: 0.04236,
      lng: 32.4435,
    },
    kampala: { name: "Kampala City Center", lat: 0.347596, lng: 32.58252 },
  };

  document.addEventListener("DOMContentLoaded", function () {
    const params = new URLSearchParams(window.location.search);
    const bookedDest = (params.get("booked_dest") || "").trim();
    if (!bookedDest) return;

    const lower = bookedDest.toLowerCase();
    let matchedSite = null;
    for (const key of Object.keys(BOOKED_ROUTE_DESTINATIONS)) {
      if (lower.includes(key)) {
        matchedSite = BOOKED_ROUTE_DESTINATIONS[key];
        break;
      }
    }

    if (matchedSite) {
      window.ptActiveRoutePins = [
        {
          name: "Pearl Trails HQ (Nagojje, Mukono)",
          lat: 0.4321,
          lng: 32.8794,
        },
        { name: "Kampala City Center", lat: 0.347596, lng: 32.58252 },
        matchedSite,
      ];
      setTimeout(function () {
        window.openLiveSafariModal();
      }, 350);
    }
  });
};
