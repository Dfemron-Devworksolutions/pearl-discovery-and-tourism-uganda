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

let inAppLeafletMap = null;
let inAppRouteLayerGroup = null;
let inAppBaseLayers = {};
let lastComputedRouteData = null;

window.openLiveSafariModal = async function () {
  let points = [];
  if (
    Array.isArray(window.ptActiveRoutePins) &&
    window.ptActiveRoutePins.length >= 2
  ) {
    points = window.ptActiveRoutePins.map((p, idx) => ({
      name: p.name || "Site " + (idx + 1),
      lat: parseFloat(p.lat),
      lng: parseFloat(p.lng),
    }));
  } else {
    points = [
      { name: "Pearl Trails HQ (Nagojje, Mukono)", lat: 0.4321, lng: 32.8794 },
      { name: "Source of the Nile (Jinja)", lat: 0.44786, lng: 33.20261 },
    ];
  }

  let modal = document.getElementById("inAppMapModal");
  if (!modal) {
    modal = document.createElement("div");
    modal.id = "inAppMapModal";
    modal.style.cssText =
      "display:flex; position:fixed; inset:0; background:rgba(4,10,8,0.96); z-index:999999; align-items:center; justify-content:center; padding:12px;";
    modal.innerHTML = `
            <div style="background:#13201b; border:1px solid #00f59b; border-radius:12px; width:100%; max-width:1260px; max-height:94vh; display:flex; flex-direction:column; overflow:hidden;">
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
                            <option value="satellite">Map View: Satellite + Hybrid Roads</option>
                            <option value="streets">Map View: Detailed Road Network</option>
                            <option value="topo">Map View: Topographic &amp; Terrain</option>
                        </select>
                    </div>
                </div>

                <div id="routeSummaryKpis" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:8px; padding:10px 14px; background:#0e1915; border-bottom:1px solid #243b32; font-size:12.5px;"></div>

                <div style="display:grid; grid-template-columns:1.45fr 1fr; flex:1; overflow-y:auto;" id="modalSplitBody">
                    <div style="padding:10px; background:#0e1915; display:flex; flex-direction:column;">
                        <div id="inAppLiveLeafletCanvas" style="width:100%; height:460px; min-height:460px; border-radius:8px; border:1px solid #243b32; background:#1e293b; z-index:1;"></div>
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
    };

    document.getElementById("inAppTravelModeFilter").onchange = function () {
      if (lastComputedRouteData)
        window.renderRouteSummaryAndTable(lastComputedRouteData);
    };
  }

  modal.style.display = "flex";
  document.getElementById("mappedSitesBadge").textContent =
    points.length + " Mapped Sites";

  // 1. Initialize Leaflet Map Safely
  try {
    if (inAppLeafletMap) {
      inAppLeafletMap.remove();
      inAppLeafletMap = null;
    }

    if (typeof L !== "undefined") {
      const esriHost = ["server", "arcgisonline", "com"].join(".");
      const osmHost = ["tile", "openstreetmap", "org"].join(".");
      const topoHost = ["tile", "opentopomap", "org"].join(".");
      const esriPath = "https://" + esriHost + "/ArcGIS/rest/services";

      const satLayer = L.layerGroup([
        L.tileLayer(esriPath + "/World_Imagery/MapServer/tile/{z}/{y}/{x}", {
          maxZoom: 18,
        }),
        L.tileLayer(
          esriPath +
            "/Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}",
          { maxZoom: 18 },
        ),
        L.tileLayer(
          esriPath +
            "/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}",
          { maxZoom: 18 },
        ),
      ]);
      const streetLayer = L.tileLayer(
        "https://" + osmHost + "/{z}/{x}/{y}.png",
        { maxZoom: 19 },
      );
      const topoLayer = L.tileLayer(
        "https://" + topoHost + "/{z}/{x}/{y}.png",
        { maxZoom: 17 },
      );

      inAppBaseLayers = {
        satellite: satLayer,
        streets: streetLayer,
        topo: topoLayer,
      };

      const selectedView =
        (document.getElementById("inAppTileLayer") || {}).value || "satellite";
      inAppLeafletMap = L.map("inAppLiveLeafletCanvas", {
        center: [points[0].lat, points[0].lng],
        zoom: 7,
        layers: [inAppBaseLayers[selectedView] || satLayer],
      });

      inAppRouteLayerGroup = L.layerGroup().addTo(inAppLeafletMap);

      const tileSelect = document.getElementById("inAppTileLayer");
      if (tileSelect) {
        tileSelect.onchange = function () {
          const val = this.value;
          Object.keys(inAppBaseLayers).forEach((k) => {
            if (inAppLeafletMap.hasLayer(inAppBaseLayers[k])) {
              inAppLeafletMap.removeLayer(inAppBaseLayers[k]);
            }
          });
          if (inAppBaseLayers[val]) {
            inAppBaseLayers[val].addTo(inAppLeafletMap);
          }
          inAppLeafletMap.invalidateSize(true);
        };
      }

      [80, 250, 600].forEach((ms) =>
        setTimeout(() => {
          if (inAppLeafletMap) inAppLeafletMap.invalidateSize(true);
        }, ms),
      );
    }
  } catch (mapErr) {
    console.error("Map init warning:", mapErr);
  }

  // 2. Render Instant Baseline Calculations First (Never gets stuck loading!)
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

  // 3. Plot Markers & Aerial Line on Map
  const latLngList = points.map((p) => [p.lat, p.lng]);
  if (inAppRouteLayerGroup) {
    inAppRouteLayerGroup.clearLayers();
    points.forEach((p, idx) => {
      const badge =
        idx === 0 ? "START" : idx === points.length - 1 ? "END" : "STOP " + idx;
      L.marker([p.lat, p.lng])
        .bindPopup(
          "<strong>[" +
            badge +
            "] " +
            p.name +
            "</strong><br>Lat: " +
            p.lat.toFixed(5) +
            ", Lng: " +
            p.lng.toFixed(5),
        )
        .bindTooltip(badge + ": " + p.name, {
          permanent: true,
          direction: "top",
          offset: [0, -10],
        })
        .addTo(inAppRouteLayerGroup);
    });
    L.polyline(latLngList, {
      color: "#ffb703",
      weight: 2.5,
      dashArray: "6, 8",
      opacity: 0.9,
    })
      .bindTooltip("Aerial Distance Path")
      .addTo(inAppRouteLayerGroup);
    if (inAppLeafletMap && latLngList.length >= 2) {
      inAppLeafletMap.fitBounds(L.latLngBounds(latLngList), {
        padding: [35, 35],
      });
    }
  }

  // 4. Fetch Live OSRM Road Geometry & Exact Highway Distances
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
        "?overview=full&geometries=geojson&steps=false",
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
        if (osrmRoute.geometry && inAppRouteLayerGroup) {
          const roadLatLngs = osrmRoute.geometry.coordinates.map((c) => [
            c[1],
            c[0],
          ]);
          const roadPoly = L.polyline(roadLatLngs, {
            color: "#00f59b",
            weight: 5,
            opacity: 0.95,
          })
            .bindTooltip("Actual Usable Road Path")
            .addTo(inAppRouteLayerGroup);
          inAppLeafletMap.fitBounds(roadPoly.getBounds(), {
            padding: [35, 35],
          });
        }
      }
    }
  } catch (e) {}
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
