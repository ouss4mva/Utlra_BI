/* Ultra : JavaScript natif, sans dépendance */
(function () {
    'use strict';

    // Dossier de base de l'application (sous-dossier XAMPP ou racine)
    var meta = document.querySelector('meta[name="base-url"]');
    var baseUrl = meta ? meta.getAttribute('content') : '';

    /**
     * Appel de l'API JSON : renvoie "data" si ok, sinon lève une Error avec le message de l'API.
     * Ajoute le jeton CSRF s'il est présent dans la page (<meta name="csrf-token">).
     */
    function api(path, options) {
        options = options || {};
        var headers = Object.assign({ 'Accept': 'application/json' }, options.headers || {});
        var csrf = document.querySelector('meta[name="csrf-token"]');
        if (csrf) {
            headers['X-CSRF-Token'] = csrf.getAttribute('content');
        }
        if (options.body && typeof options.body !== 'string') {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(options.body);
        }
        return fetch(baseUrl + '/api/v1' + path, Object.assign({}, options, {
            headers: headers,
            credentials: 'same-origin'
        }))
            .then(function (res) {
                return res.json().catch(function () {
                    return { ok: false, error: 'Invalid server response' };
                });
            })
            .then(function (payload) {
                if (!payload.ok) {
                    throw new Error(payload.error || 'Request failed');
                }
                return payload.data;
            });
    }

    // Exposé pour les futurs scripts de page
    window.Ultra = { baseUrl: baseUrl, api: api };

    // Inscription : pays puis villes en cascade (GET /api/v1/countries/{iso}/cities)
    var countrySelect = document.querySelector('[data-country-select]');
    var citySelect = document.querySelector('[data-city-select]');
    if (countrySelect && citySelect) {
        var loadCities = function (selected) {
            var iso = countrySelect.value;
            citySelect.innerHTML = '';
            citySelect.appendChild(new Option(iso ? 'Loading cities…' : 'Select a country first', ''));
            citySelect.disabled = !iso;
            if (!iso) {
                return;
            }
            api('/countries/' + encodeURIComponent(iso) + '/cities')
                .then(function (cities) {
                    citySelect.innerHTML = '';
                    citySelect.appendChild(new Option(cities.length ? 'Select a city' : 'No city available', ''));
                    cities.forEach(function (city) {
                        var option = new Option(city.name, String(city.id));
                        option.selected = String(city.id) === selected;
                        citySelect.appendChild(option);
                    });
                    citySelect.disabled = false;
                })
                .catch(function () {
                    citySelect.innerHTML = '';
                    citySelect.appendChild(new Option('Could not load cities', ''));
                });
        };
        countrySelect.addEventListener('change', function () { loadCities(''); });
        // Formulaire réaffiché sans villes (ou retour arrière du navigateur) : recharger
        if (countrySelect.value && citySelect.options.length <= 1) {
            loadCities(citySelect.getAttribute('data-selected') || '');
        }
    }

    // Indicateur d'état de l'API sur la page d'accueil
    var badge = document.querySelector('[data-health]');
    if (badge) {
        api('/health')
            .then(function (data) {
                badge.textContent = 'online — database ' + data.db;
                badge.classList.add('is-up');
            })
            .catch(function (err) {
                badge.textContent = 'offline — ' + err.message;
                badge.classList.add('is-down');
            });
    }
})();
