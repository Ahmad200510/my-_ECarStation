import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

document.addEventListener('DOMContentLoaded', () => {
  const element = document.getElementById('stationMap');

  if (element) {
    const stations = JSON.parse(element.dataset.stations || '[]');
    const map = L.map(element, { scrollWheelZoom: false }).setView([24.7, 46.7], 5);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '&copy; OpenStreetMap contributors',
      maxZoom: 19
    }).addTo(map);

    const markers = stations
      .filter(station => Number.isFinite(station.latitude) && Number.isFinite(station.longitude))
      .map(station => {
        const marker = L.circleMarker([station.latitude, station.longitude], {
          radius: 8,
          color: station.status === 'active' ? '#198754' : '#6c757d',
          fillOpacity: 0.85
        }).addTo(map);
        const popup = document.createElement('div');
        const name = document.createElement('strong');
        const details = document.createElement('div');

        name.textContent = station.name;
        details.textContent = `${station.city} · ${station.chargers_label} · ${station.status_label}`;
        popup.append(name, details);
        marker.bindPopup(popup);

        return marker;
      });

    if (markers.length > 1) {
      map.fitBounds(L.featureGroup(markers).getBounds().pad(0.15));
    } else if (markers.length === 1) {
      map.setView(markers[0].getLatLng(), 12);
    }
  }

  const picker = document.getElementById('stationLocationPicker');
  if (picker) {
    const latitudeInput = document.getElementById('latitude');
    const longitudeInput = document.getElementById('longitude');
    const hasInitialLocation = latitudeInput.value !== '' && longitudeInput.value !== '';
    const initialLocation = hasInitialLocation
      ? [Number(latitudeInput.value), Number(longitudeInput.value)]
      : [24.7, 46.7];
    const map = L.map(picker).setView(initialLocation, hasInitialLocation ? 12 : 5);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '&copy; OpenStreetMap contributors',
      maxZoom: 19
    }).addTo(map);

    let marker = hasInitialLocation ? L.marker(initialLocation).addTo(map) : null;
    map.on('click', event => {
      const { lat, lng } = event.latlng;
      latitudeInput.value = lat.toFixed(8);
      longitudeInput.value = lng.toFixed(8);

      if (marker) marker.setLatLng(event.latlng);
      else marker = L.marker(event.latlng).addTo(map);
    });
  }
});
