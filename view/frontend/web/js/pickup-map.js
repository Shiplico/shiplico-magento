/**
 * Loads the library of the map before the list of the pickup points.
 */
define(['Shiplico_Connector/leaflet/leaflet'], function (leaflet) {
    'use strict';

    window.L = leaflet;

    return function () {
        require(['Shiplico_Connector/js/pickup-point']);
    };
});
