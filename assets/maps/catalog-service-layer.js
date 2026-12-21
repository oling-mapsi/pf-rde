const EMPTY_FEATURE_COLLECTION = { type: 'FeatureCollection', features: [] };
const VECTOR_STYLES = [
    { type: 'fill', geometry: 'Polygon', paint: { 'fill-color': '#563ab3', 'fill-opacity': 0.3 } },
    { type: 'line', geometry: 'LineString', paint: { 'line-color': '#563ab3', 'line-width': 3 } },
    { type: 'circle', geometry: 'Point', paint: {
        'circle-color': '#563ab3', 'circle-radius': 5, 'circle-stroke-width': 1, 'circle-stroke-color': '#fff',
    } },
];

function serviceUrl(layer, bounds) {
    const url = new URL(layer.url);
    const query = url.searchParams;
    const savedVersion = [...query].find(([key]) => key.toLowerCase() === 'version')?.[1];
    const isWms = layer.serviceType === 'wms';
    const version = isWms
        ? (savedVersion === '1.1.1' ? savedVersion : '1.3.0')
        : (['1.0.0', '1.1.0'].includes(savedVersion) ? savedVersion : '2.0.0');
    const vectorCrs = version === '1.0.0' ? 'EPSG:4326' : 'urn:ogc:def:crs:OGC:1.3:CRS84';
    // Keep service-specific parameters and replace any operation parameters from the source URL.
    const operationKeys = [
        'service', 'request', 'version', 'layers', 'styles', 'format', 'transparent',
        'srs', 'crs', 'bbox', 'width', 'height', 'typename', 'typenames',
        'count', 'maxfeatures', 'srsname', 'outputformat', 'resulttype',
    ];
    for (const key of [...query.keys()]) {
        if (operationKeys.includes(key.toLowerCase())) {
            query.delete(key);
        }
    }
    const params = isWms ? {
        service: 'WMS', version, request: 'GetMap', layers: layer.serviceLayerName,
        styles: '', format: 'image/png', transparent: 'true',
        [version === '1.3.0' ? 'crs' : 'srs']: 'EPSG:3857',
        bbox: '{bbox-epsg-3857}', width: '256', height: '256',
    } : {
        service: 'WFS', version, request: 'GetFeature',
        [version === '2.0.0' ? 'typeNames' : 'typeName']: layer.serviceLayerName,
        [version === '2.0.0' ? 'count' : 'maxFeatures']: '1000',
        srsName: vectorCrs, outputFormat: 'application/json',
        bbox: [bounds.getWest(), bounds.getSouth(), bounds.getEast(), bounds.getNorth(), vectorCrs].join(','),
    };

    for (const [key, value] of Object.entries(params)) {
        query.set(key, value);
    }
    url.hash = '';

    return url.href.replace('%7Bbbox-epsg-3857%7D', '{bbox-epsg-3857}');
}

export function addCatalogServiceLayer(map, layer, visible) {
    const source = layer.id;
    const isWms = layer.serviceType === 'wms';
    const attribution = typeof layer.attribution === 'string' ? layer.attribution : '';
    const layout = { visibility: visible ? 'visible' : 'none' };

    if (isWms) {
        map.addSource(source, { type: 'raster', tiles: [serviceUrl(layer)], tileSize: 256, attribution });
        map.addLayer({ id: source, type: 'raster', source, layout });

        return (enabled) => map.setLayoutProperty(source, 'visibility', enabled ? 'visible' : 'none');
    }

    map.addSource(source, {
        type: 'geojson',
        data: visible ? serviceUrl(layer, map.getBounds()) : EMPTY_FEATURE_COLLECTION,
        attribution,
    });
    for (const { type, geometry, paint } of VECTOR_STYLES) {
        map.addLayer({ id: `${source}-${type}`, type, source, filter: ['==', ['geometry-type'], geometry], layout, paint });
    }

    let active = visible;
    const refresh = () => {
        if (active) {
            map.getSource(source).setData(serviceUrl(layer, map.getBounds()));
        }
    };
    map.on('moveend', refresh);

    return (enabled) => {
        active = enabled;
        refresh();
        for (const { type } of VECTOR_STYLES) {
            map.setLayoutProperty(`${source}-${type}`, 'visibility', enabled ? 'visible' : 'none');
        }
    };
}
