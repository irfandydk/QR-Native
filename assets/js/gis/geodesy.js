/**
 * QR-SAR - Tactical Maritime GIS Geodetic & Spatial Math Module
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * Provides spherical trigonometry, Haversine nautical distance, bearing azimuth,
 * destination point calculation, and geodesic polygon area according to IAMSAR & Basarnas standards.
 */

(function (global) {
  'use strict';

  global.QrSarGis = global.QrSarGis || {};

  const EARTH_RADIUS_KM = 6371.0088;
  const KM_PER_NM = 1.852;

  const Geodesy = {
    EARTH_RADIUS_KM,
    KM_PER_NM,
    /**
     * Convert decimal latitude and longitude to Basarnas DMS string.
     * @param {number} lat
     * @param {number} lng
     * @returns {string}
     */
    decimalToDms(lat, lng) {
      if (global.QrSarUtils && typeof global.QrSarUtils.formatDmsPair === 'function') {
        return global.QrSarUtils.formatDmsPair(lat, lng);
      }
      // Fallback bila common.js belum dimuat (gis.php memuat geodesy.js lebih dulu): format sama dengan QrSarUtils & GeoHelper PHP
      function formatDmsPart(val, isLat) {
        const dir = isLat ? (val < 0 ? 'S' : 'N') : (val < 0 ? 'W' : 'E');
        const absVal = Math.abs(val);
        let d = Math.floor(absVal);
        const mFloat = (absVal - d) * 60;
        let m = Math.floor(mFloat);
        let s = Math.round((mFloat - m) * 60 * 10) / 10;
        if (s >= 60) {
          s = 0;
          m += 1;
          if (m >= 60) {
            m = 0;
            d += 1;
          }
        }
        const padD = String(d).padStart(isLat ? 2 : 3, '0');
        return `${padD}° ${String(m).padStart(2, '0')}' ${s.toFixed(1).padStart(4, '0')}" ${dir}`;
      }
      return `${formatDmsPart(lat, true)} - ${formatDmsPart(lng, false)}`;
    },

    /**
     * Robust coordinate parser supporting standard DMS, DDM, Signed Decimal, and Indonesian Cardinal (U/S/T/B).
     * @param {string} text
     * @returns {{ lat: number, lng: number }|null}
     */
    parseCoordinatesString(text) {
      if (!text || typeof text !== 'string') return null;
      if (global.QrSarUtils && typeof global.QrSarUtils.parseCoordinatesString === 'function') {
        const res = global.QrSarUtils.parseCoordinatesString(text);
        if (res) return res;
      }

      const clean = text.trim();
      if (!clean) return null;

      // Normalise Indonesian cardinal letters (LS -> S, LU -> N, BT -> E, BB -> W)
      const norm = clean
        .replace(/\bLS\b/gi, 'S')
        .replace(/\bLU\b/gi, 'N')
        .replace(/\bBT\b/gi, 'E')
        .replace(/\bBB\b/gi, 'W');

      // 1. Full DMS Regex: e.g. 04° 02' 16" S, 122° 29' 12" E
      const dmsRegex = /(\d{1,2})[°\s]+(\d{1,2})['\s]+(\d{1,2}(?:\.\d+)?)["]?\s*([NSns])\s*[-–,\s/]+\s*(\d{1,3})[°\s]+(\d{1,2})['\s]+(\d{1,2}(?:\.\d+)?)["]?\s*([EWew])/i;
      const mDms = norm.match(dmsRegex);
      if (mDms) {
        let lat = parseFloat(mDms[1]) + parseFloat(mDms[2]) / 60 + parseFloat(mDms[3]) / 3600;
        if (mDms[4].toUpperCase() === 'S') lat = -lat;
        let lng = parseFloat(mDms[5]) + parseFloat(mDms[6]) / 60 + parseFloat(mDms[7]) / 3600;
        if (mDms[8].toUpperCase() === 'W') lng = -lng;
        if (!isNaN(lat) && !isNaN(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
          return { lat, lng };
        }
      }

      // 2. DDM (Degrees Decimal Minutes) Regex: e.g. 04° 02.266' S, 122° 29.200' E
      const ddmRegex = /(\d{1,2})[°\s]+(\d{1,2}(?:\.\d+)?)[']?\s*([NSns])\s*[-–,\s/]+\s*(\d{1,3})[°\s]+(\d{1,2}(?:\.\d+)?)[']?\s*([EWew])/i;
      const mDdm = norm.match(ddmRegex);
      if (mDdm) {
        let lat = parseFloat(mDdm[1]) + parseFloat(mDdm[2]) / 60;
        if (mDdm[3].toUpperCase() === 'S') lat = -lat;
        let lng = parseFloat(mDdm[4]) + parseFloat(mDdm[5]) / 60;
        if (mDdm[6].toUpperCase() === 'W') lng = -lng;
        if (!isNaN(lat) && !isNaN(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
          return { lat, lng };
        }
      }

      // 3. Decimal with Cardinal direction: e.g. 4.0376 S, 122.4866 E
      const decCardRegex = /(\d{1,2}(?:\.\d+)?)\s*([NSns])\s*[-–,\s/]+\s*(\d{1,3}(?:\.\d+)?)\s*([EWew])/i;
      const mDecCard = norm.match(decCardRegex);
      if (mDecCard) {
        let lat = parseFloat(mDecCard[1]);
        if (mDecCard[2].toUpperCase() === 'S') lat = -lat;
        let lng = parseFloat(mDecCard[3]);
        if (mDecCard[4].toUpperCase() === 'W') lng = -lng;
        if (!isNaN(lat) && !isNaN(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
          return { lat, lng };
        }
      }

      // 4. Standard Signed Decimal: e.g. -4.037664, 122.486662
      const decRegex = /([-+]?\d{1,2}(?:\.\d+)?)\s*[,;\s]+\s*([-+]?\d{1,3}(?:\.\d+)?)/;
      const mDec = clean.match(decRegex);
      if (mDec) {
        const lat = parseFloat(mDec[1]);
        const lng = parseFloat(mDec[2]);
        if (!isNaN(lat) && !isNaN(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
          return { lat, lng };
        }
      }

      return null;
    },

    /**
     * Compute Great-Circle Haversine distance and initial bearing azimuth between two points.
     * Uses WGS84/IUGG mean Earth radius (6371.0088 km) and exact IHO 1 NM = 1.852 km.
     * @param {number} lat1
     * @param {number} lon1
     * @param {number} lat2
     * @param {number} lon2
     * @returns {{ km: number, nm: number, kmRaw: number, nmRaw: number, bearing: number, headingName: string }}
     */
    calculateDistanceHaversine(lat1, lon1, lat2, lon2) {
      const dLat = ((lat2 - lat1) * Math.PI) / 180;
      const dLon = ((lon2 - lon1) * Math.PI) / 180;
      const aRaw =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos((lat1 * Math.PI) / 180) *
        Math.cos((lat2 * Math.PI) / 180) *
        Math.sin(dLon / 2) *
        Math.sin(dLon / 2);
      const a = Math.max(0, Math.min(1, aRaw));
      const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
      const km = EARTH_RADIUS_KM * c;
      const nm = km / KM_PER_NM;

      const y = Math.sin(dLon) * Math.cos((lat2 * Math.PI) / 180);
      const x =
        Math.cos((lat1 * Math.PI) / 180) * Math.sin((lat2 * Math.PI) / 180) -
        Math.sin((lat1 * Math.PI) / 180) * Math.cos((lat2 * Math.PI) / 180) * Math.cos(dLon);
      let brng = (Math.atan2(y, x) * 180) / Math.PI;
      brng = (brng + 360) % 360;

      const headings = ['Utara', 'Timur Laut', 'Timur', 'Tenggara', 'Selatan', 'Barat Daya', 'Barat', 'Barat Laut'];
      const bearing = Math.round(brng) % 360;
      const headingIdx = Math.round(brng / 45) % 8;

      return {
        km: Math.round(km * 100) / 100,
        nm: Math.round(nm * 100) / 100,
        kmRaw: km,
        nmRaw: nm,
        bearing,
        headingName: headings[headingIdx]
      };
    },

    /**
     * Single Source of Truth route distance (raw unrounded leg sum -> round once)
     * and direct Start -> End bearing/radial.
     * @param {Array<{lat:number,lng:number}|[number,number]>} points
     * @returns {{ totalKmRaw: number, totalNmRaw: number, totalKm: number, totalNm: number, bearing: number, headingName: string }}
     */
    calculateRouteMetrics(points) {
      const valid = [];
      if (Array.isArray(points)) {
        for (let i = 0; i < points.length; i++) {
          const p = points[i];
          if (!p) continue;
          const lat = Number(Array.isArray(p) ? p[0] : p.lat);
          const lng = Number(Array.isArray(p) ? p[1] : p.lng);
          if (Number.isFinite(lat) && Number.isFinite(lng)) {
            valid.push({ lat, lng });
          }
        }
      }

      if (valid.length < 2) {
        return {
          totalKmRaw: 0,
          totalNmRaw: 0,
          totalKm: 0,
          totalNm: 0,
          bearing: 0,
          headingName: 'Utara'
        };
      }

      let totalKmRaw = 0;
      for (let i = 0; i < valid.length - 1; i++) {
        totalKmRaw += this.calculateDistanceHaversine(
          valid[i].lat,
          valid[i].lng,
          valid[i + 1].lat,
          valid[i + 1].lng
        ).kmRaw;
      }

      const totalNmRaw = totalKmRaw / KM_PER_NM;
      const direct = this.calculateDistanceHaversine(
        valid[0].lat,
        valid[0].lng,
        valid[valid.length - 1].lat,
        valid[valid.length - 1].lng
      );

      return {
        totalKmRaw,
        totalNmRaw,
        totalKm: Math.round(totalKmRaw * 100) / 100,
        totalNm: Math.round(totalNmRaw * 100) / 100,
        bearing: direct.bearing,
        headingName: direct.headingName
      };
    },

    /**
     * Format duration in integer minutes to official Indonesian SAR text (e.g. "1 Jam", "2 Jam 15 Menit", "45 Menit").
     * @param {number} totalMinutes
     * @returns {string}
     */
    formatDurationIndo(totalMinutes) {
      const mins = Math.round(Number(totalMinutes) || 0);
      if (mins <= 0) return '0 Menit';
      if (mins < 60) return `${mins} Menit`;
      const h = Math.floor(mins / 60);
      const m = mins % 60;
      return m > 0 ? `${h} Jam ${m} Menit` : `${h} Jam`;
    },

    /**
     * Compute Hybrid (Land + Sea) per-mode distance & ETA breakdown SSOT.
     * Ensures exact arithmetic consistency: totalEtaMins === landEtaMins + seaEtaMins.
     * @param {Object} routeMeta
     * @param {number|null} [totalKmRaw=null]
     * @param {number} [fallbackSeaKnots=20]
     * @param {number} [fallbackLandKmh=50]
     * @returns {Object|null}
     */
    calculateHybridBreakdown(routeMeta, totalKmRaw = null, fallbackSeaKnots = 20, fallbackLandKmh = 50) {
      if (!routeMeta || typeof routeMeta !== 'object' || routeMeta.mode !== 'auto_hybrid') {
        return null;
      }
      const landKmRaw = Math.max(0, Number(routeMeta.landKm) || 0);
      const seaKmRaw = Math.max(0, Number(routeMeta.seaKm) || 0);
      if (landKmRaw <= 0 && seaKmRaw <= 0) {
        return null;
      }

      const seaNmRaw = seaKmRaw / KM_PER_NM;
      const totKmRaw = (totalKmRaw !== null && Number.isFinite(Number(totalKmRaw)) && Number(totalKmRaw) > 0)
        ? Number(totalKmRaw)
        : (landKmRaw + seaKmRaw);
      const totNmRaw = totKmRaw / KM_PER_NM;

      const landSpeedKmh = Math.max(0.1, Number(routeMeta.landSpeedKmh) || Number(fallbackLandKmh) || 50);
      const seaSpeedKnots = Math.max(0.1, Number(routeMeta.seaSpeedKnots) || Number(fallbackSeaKnots) || 20);

      const landEtaMins = landKmRaw > 0 ? Math.max(1, Math.round((landKmRaw / landSpeedKmh) * 60)) : 0;
      const seaEtaMins = seaNmRaw > 0 ? Math.max(1, Math.round((seaNmRaw / seaSpeedKnots) * 60)) : 0;
      const totalEtaMins = landEtaMins + seaEtaMins;

      return {
        isHybrid: true,
        landKmRaw,
        seaKmRaw,
        seaNmRaw,
        totalKmRaw: totKmRaw,
        totalNmRaw: totNmRaw,
        landKm: Math.round(landKmRaw * 100) / 100,
        seaKm: Math.round(seaKmRaw * 100) / 100,
        seaNm: Math.round(seaNmRaw * 100) / 100,
        totalKm: Math.round(totKmRaw * 100) / 100,
        totalNm: Math.round(totNmRaw * 100) / 100,
        landSpeedKmh,
        seaSpeedKnots,
        landEtaMins,
        seaEtaMins,
        totalEtaMins,
        landEtaStr: this.formatDurationIndo(landEtaMins),
        seaEtaStr: this.formatDurationIndo(seaEtaMins),
        totalEtaStr: this.formatDurationIndo(totalEtaMins)
      };
    },

    /**
     * Unified ETA calculation supporting single-speed routes (knot/kmh/ms) and Hybrid dual-speed route_meta.
     * @param {Object} routeOrMetrics
     * @param {number} [fallbackSpeedKnots=20]
     * @param {string} [fallbackSpeedUnit='knot']
     * @returns {number} ETA in minutes
     */
    calculateRouteEtaMinutes(routeOrMetrics, fallbackSpeedKnots = 20, fallbackSpeedUnit = 'knot') {
      if (!routeOrMetrics || typeof routeOrMetrics !== 'object') return 0;

      const meta = routeOrMetrics.route_meta && typeof routeOrMetrics.route_meta === 'object'
        ? routeOrMetrics.route_meta
        : null;

      if (meta && meta.mode === 'auto_hybrid') {
        const landKm = Math.max(0, Number(meta.landKm) || 0);
        const seaKm = Math.max(0, Number(meta.seaKm) || 0);
        if (landKm > 0 || seaKm > 0) {
          const landSpeedKmh = Math.max(0.1, Number(meta.landSpeedKmh) || 50);
          const seaSpeedKnots = Math.max(
            0.1,
            Number(meta.seaSpeedKnots) || Number(routeOrMetrics.vesselSpeedKnots) || Number(fallbackSpeedKnots) || 20
          );
          const seaSpeedKmh = seaSpeedKnots * KM_PER_NM;
          return ((landKm / landSpeedKmh) + (seaKm / seaSpeedKmh)) * 60;
        }
      }

      let totalKmRaw = Number(routeOrMetrics.totalKmRaw);
      let totalNmRaw = Number(routeOrMetrics.totalNmRaw);
      if (!Number.isFinite(totalKmRaw) || totalKmRaw <= 0) {
        if (Number.isFinite(Number(routeOrMetrics.totalDistanceKm)) && Number(routeOrMetrics.totalDistanceKm) > 0) {
          totalKmRaw = Number(routeOrMetrics.totalDistanceKm);
          totalNmRaw = totalKmRaw / KM_PER_NM;
        } else {
          const pathPts = this.getRoutePathPoints(routeOrMetrics);
          const m = this.calculateRouteMetrics(pathPts);
          totalKmRaw = m.totalKmRaw;
          totalNmRaw = m.totalNmRaw;
        }
      }
      if (!Number.isFinite(totalNmRaw) || totalNmRaw <= 0) {
        totalNmRaw = totalKmRaw / KM_PER_NM;
      }
      if (totalKmRaw <= 0) return 0;

      const unit = String(fallbackSpeedUnit || routeOrMetrics.speedUnit || 'knot').toLowerCase();
      const speedVal = Math.max(0.1, Number(fallbackSpeedKnots) || Number(routeOrMetrics.vesselSpeedKnots) || 25);

      if (unit === 'kmh') {
        return (totalKmRaw / speedVal) * 60;
      }
      if (unit === 'ms') {
        return (totalKmRaw / (speedVal * 3.6)) * 60;
      }
      return (totalNmRaw / speedVal) * 60;
    },

    /**
     * Encode coordinates into Google Encoded Polyline format (default precision 5).
     * @param {Array<{lat:number,lng:number}|[number,number]>} points
     * @param {number} [precision=5]
     * @returns {string}
     */
    encodePolyline(points, precision = 5) {
      if (!Array.isArray(points) || points.length === 0) return '';
      const factor = Math.pow(10, precision);
      let prevLat = 0;
      let prevLng = 0;
      let out = '';

      const encodeSigned = (val) => {
        let v = val < 0 ? ~(val << 1) : (val << 1);
        let chunk = '';
        while (v >= 0x20) {
          chunk += String.fromCharCode((0x20 | (v & 0x1f)) + 63);
          v >>= 5;
        }
        chunk += String.fromCharCode(v + 63);
        return chunk;
      };

      for (let i = 0; i < points.length; i++) {
        const p = points[i];
        if (!p) continue;
        const latF = Number(Array.isArray(p) ? p[0] : p.lat);
        const lngF = Number(Array.isArray(p) ? p[1] : p.lng);
        if (!Number.isFinite(latF) || !Number.isFinite(lngF)) continue;
        const lat = Math.round(latF * factor);
        const lng = Math.round(lngF * factor);
        out += encodeSigned(lat - prevLat) + encodeSigned(lng - prevLng);
        prevLat = lat;
        prevLng = lng;
      }
      return out;
    },

    /**
     * Decode Google Encoded Polyline safely into Array<{lat:number,lng:number}>.
     * Returns [] on empty, truncated, or corrupted input without throwing.
     * @param {string} encoded
     * @param {number} [precision=5]
     * @returns {Array<{lat: number, lng: number}>}
     */
    decodePolyline(encoded, precision = 5) {
      if (typeof encoded !== 'string' || encoded.length === 0) return [];
      const factor = Math.pow(10, precision);
      let index = 0;
      const len = encoded.length;
      let lat = 0;
      let lng = 0;
      const points = [];

      while (index < len) {
        let shift = 0;
        let result = 0;
        let b = 0;
        do {
          if (index >= len) return [];
          b = encoded.charCodeAt(index++) - 63;
          if (b < 0 || b > 63 || shift > 30) return [];
          result |= (b & 0x1f) << shift;
          shift += 5;
        } while (b >= 0x20);
        const dLat = (result & 1) ? ~(result >> 1) : (result >> 1);
        lat += dLat;

        shift = 0;
        result = 0;
        do {
          if (index >= len) return [];
          b = encoded.charCodeAt(index++) - 63;
          if (b < 0 || b > 63 || shift > 30) return [];
          result |= (b & 0x1f) << shift;
          shift += 5;
        } while (b >= 0x20);
        const dLng = (result & 1) ? ~(result >> 1) : (result >> 1);
        lng += dLng;

        const latF = lat / factor;
        const lngF = lng / factor;
        if (latF < -90 || latF > 90 || lngF < -180 || lngF > 180) return [];
        points.push({ lat: latF, lng: lngF });
      }
      return points;
    },

    /**
     * Unified helper: prefer decoded route_geometry when valid (>=2 pts), else fallback to route.points.
     * @param {Object} route
     * @returns {Array<{lat: number, lng: number}>}
     */
    getRoutePathPoints(route) {
      if (!route || typeof route !== 'object') return [];
      const geom = route.route_geometry || route.routeGeometry || route.encoded_polyline || '';
      if (typeof geom === 'string' && geom.length > 0) {
        const decoded = this.decodePolyline(geom, 5);
        if (decoded.length >= 2) {
          return decoded;
        }
      }
      if (Array.isArray(route.points)) {
        return route.points
          .map((p) => ({
            lat: Number(Array.isArray(p) ? p[0] : p.lat),
            lng: Number(Array.isArray(p) ? p[1] : p.lng),
            label: p && p.label ? p.label : ''
          }))
          .filter((p) => Number.isFinite(p.lat) && Number.isFinite(p.lng));
      }
      return [];
    },

    /**
     * Calculate spherical nautical polygon area in NM² and perimeter.
     * @param {Array|Object} coordsOrPoly
     * @param {string} [shapeType]
     * @param {number} [radiusNm]
     * @param {number} [boxWidthNm]
     * @param {number} [boxHeightNm]
     * @returns {{ sqKm: number, sqNm: number, hectares: number, perimeterKm: number, perimeterNm: number }}
     */
    calculatePolygonSphericalArea(coordsOrPoly, shapeType, radiusNm, boxWidthNm, boxHeightNm) {
      let coords = coordsOrPoly;
      if (coordsOrPoly && typeof coordsOrPoly === 'object' && !Array.isArray(coordsOrPoly)) {
        if (coordsOrPoly.points) {
          coords = coordsOrPoly.points;
        }
        shapeType = shapeType || coordsOrPoly.shapeType;
        radiusNm = radiusNm || coordsOrPoly.radiusNm;
        boxWidthNm = boxWidthNm || coordsOrPoly.boxWidthNm;
        boxHeightNm = boxHeightNm || coordsOrPoly.boxHeightNm;
      }

      // 1. Circle Area: A = pi * r^2
      if (shapeType === 'circle' && radiusNm && Number(radiusNm) > 0) {
        const r = Number(radiusNm);
        const sqNm = Math.PI * Math.pow(r, 2);
        const sqKm = sqNm * 3.429904;
        const perimeterNm = 2 * Math.PI * r;
        const perimeterKm = perimeterNm * 1.852;
        return {
          sqKm: Math.round(sqKm * 100) / 100,
          sqNm: Math.round(sqNm * 100) / 100,
          hectares: Math.round(sqKm * 1000) / 10,
          perimeterKm: Math.round(perimeterKm * 100) / 100,
          perimeterNm: Math.round(perimeterNm * 100) / 100
        };
      }

      // 2. Box / Rectangle Area: A = width * height
      if ((shapeType === 'box' || shapeType === 'rectangle') && boxWidthNm && boxHeightNm && Number(boxWidthNm) > 0 && Number(boxHeightNm) > 0) {
        const w = Number(boxWidthNm);
        const h = Number(boxHeightNm);
        const sqNm = w * h;
        const sqKm = sqNm * 3.429904;
        const perimeterNm = 2 * (w + h);
        const perimeterKm = perimeterNm * 1.852;
        return {
          sqKm: Math.round(sqKm * 100) / 100,
          sqNm: Math.round(sqNm * 100) / 100,
          hectares: Math.round(sqKm * 1000) / 10,
          perimeterKm: Math.round(perimeterKm * 100) / 100,
          perimeterNm: Math.round(perimeterNm * 100) / 100
        };
      }

      if (!coords || coords.length < 3) {
        return { sqKm: 0, sqNm: 0, hectares: 0, perimeterKm: 0, perimeterNm: 0 };
      }

      let sumLat = 0;
      coords.forEach(p => {
        const lat = p.lat !== undefined ? p.lat : (Array.isArray(p) ? p[0] : 0);
        sumLat += Number(lat || 0);
      });
      const meanLatRad = (sumLat / coords.length) * (Math.PI / 180);
      const cosMeanLat = Math.cos(meanLatRad);

      let areaSum = 0;
      const n = coords.length;
      for (let i = 0; i < n; i++) {
        const j = (i + 1) % n;
        const pt1 = coords[i];
        const pt2 = coords[j];
        const lng1 = pt1.lng !== undefined ? pt1.lng : (Array.isArray(pt1) ? pt1[1] : 0);
        const lat1 = pt1.lat !== undefined ? pt1.lat : (Array.isArray(pt1) ? pt1[0] : 0);
        const lng2 = pt2.lng !== undefined ? pt2.lng : (Array.isArray(pt2) ? pt2[1] : 0);
        const lat2 = pt2.lat !== undefined ? pt2.lat : (Array.isArray(pt2) ? pt2[0] : 0);

        const x1 = Number(lng1 || 0) * 60.0 * cosMeanLat;
        const y1 = Number(lat1 || 0) * 60.0;
        const x2 = Number(lng2 || 0) * 60.0 * cosMeanLat;
        const y2 = Number(lat2 || 0) * 60.0;
        areaSum += (x1 * y2) - (x2 * y1);
      }
      const sqNm = Math.abs(areaSum) / 2.0;
      const sqKm = sqNm * 3.429904;
      const hectares = sqKm * 100;

      let perimeterKm = 0;
      for (let i = 0; i < coords.length; i++) {
        const p1 = coords[i];
        const p2 = coords[(i + 1) % coords.length];
        const lat1 = p1.lat !== undefined ? p1.lat : (Array.isArray(p1) ? p1[0] : 0);
        const lng1 = p1.lng !== undefined ? p1.lng : (Array.isArray(p1) ? p1[1] : 0);
        const lat2 = p2.lat !== undefined ? p2.lat : (Array.isArray(p2) ? p2[0] : 0);
        const lng2 = p2.lng !== undefined ? p2.lng : (Array.isArray(p2) ? p2[1] : 0);
        perimeterKm += this.calculateDistanceHaversine(lat1, lng1, lat2, lng2).kmRaw;
      }
      const perimeterNm = perimeterKm / KM_PER_NM;

      return {
        sqKm: Math.round(sqKm * 100) / 100,
        sqNm: Math.round(sqNm * 100) / 100,
        hectares: Math.round(hectares * 10) / 10,
        perimeterKm: Math.round(perimeterKm * 100) / 100,
        perimeterNm: Math.round(perimeterNm * 100) / 100
      };
    },

    /**
     * Human-readable duration in Indonesian.
     * @param {number} minutes
     * @returns {string}
     */
    formatDurationIndonesian(minutes) {
      const rounded = Math.max(1, Math.round(minutes));
      const hrs = Math.floor(rounded / 60);
      const mins = rounded % 60;
      if (hrs > 0 && mins > 0) return `${hrs} Jam ${mins} Menit`;
      if (hrs > 0) return `${hrs} Jam`;
      return `${mins} Menit`;
    }
  };

  global.QrSarGis.Geodesy = Geodesy;

})(typeof window !== 'undefined' ? window : this);
