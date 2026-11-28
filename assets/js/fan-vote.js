(function () {
    var root = document.querySelector('[data-bt-fan-vote]');
    var config = window.btFanVote;
    if (!root || !config || !config.endpoints) {
        return;
    }

    var token = '';
    var session = null;
    var city = config.cities[0] || 'Aberdeen';
    var busy = false;

    function format(template, values) {
        return String(template).replace(/%(\d+)\$s/g, function (_, index) {
            var value = values[Number(index) - 1];
            return value === undefined || value === null ? '' : String(value);
        });
    }

    function withQuery(url, params) {
        var target = new URL(url, window.location.origin);
        Object.keys(params).forEach(function (key) {
            target.searchParams.set(key, params[key]);
        });
        return target.toString();
    }

    function api(url, options) {
        var headers = {
            'Content-Type': 'application/json',
            'X-WP-Nonce': config.nonce
        };
        if (token) {
            headers['X-BT-Fan-Vote-Token'] = token;
        }
        return fetch(url, {
            method: options && options.method ? options.method : 'GET',
            credentials: 'same-origin',
            headers: headers,
            body: options && options.body ? JSON.stringify(options.body) : undefined
        }).then(function (response) {
            return response.json().catch(function () {
                return {};
            }).then(function (data) {
                if (!response.ok) {
                    var error = new Error((data && data.message) || config.i18n.failed);
                    error.payload = data || {};
                    throw error;
                }
                return data;
            });
        });
    }

    function remainingText(count) {
        if (count === 0) {
            return config.i18n.noneLeft;
        }
        if (count === 1) {
            return config.i18n.voteLeft;
        }
        return format(config.i18n.votesLeft, [String(count)]);
    }

    function setStatus(message) {
        var status = root.querySelector('[data-status]');
        if (status) {
            status.textContent = message || '';
        }
    }

    function shell() {
        root.textContent = '';
        var wrap = document.createElement('div');
        wrap.className = 'bt-fan-vote-wrap';

        var header = document.createElement('header');
        var eyebrow = document.createElement('span');
        eyebrow.className = 'bt-eyebrow';
        eyebrow.textContent = config.i18n.eyebrow;
        var pill = document.createElement('span');
        pill.className = 'bt-pill';
        pill.textContent = config.i18n.pill;
        header.append(eyebrow, pill);

        var title = document.createElement('h1');
        title.append(document.createTextNode((config.i18n.titleLead || 'You pick') + ' '));
        var gold = document.createElement('span');
        gold.textContent = config.i18n.titleAccent || 'the lineup.';
        title.append(gold);

        var intro = document.createElement('p');
        intro.textContent = config.i18n.intro;

        var gate = document.createElement('div');
        gate.className = 'bt-panel';
        gate.setAttribute('data-gate', '');

        var cityPanel = document.createElement('div');
        cityPanel.className = 'bt-panel';
        var cityLabel = document.createElement('label');
        cityLabel.htmlFor = 'bt-fan-vote-city';
        cityLabel.textContent = config.i18n.cityLabel;
        var select = document.createElement('select');
        select.id = 'bt-fan-vote-city';
        config.cities.forEach(function (name) {
            var option = document.createElement('option');
            option.value = name;
            option.textContent = name;
            if (name === city) {
                option.selected = true;
            }
            select.append(option);
        });
        select.addEventListener('change', function () {
            city = select.value;
            setStatus('');
            loadBoard();
        });
        cityPanel.append(cityLabel, select);

        var heading = document.createElement('h2');
        heading.setAttribute('data-heading', '');
        var list = document.createElement('div');
        list.setAttribute('data-artists', '');
        var status = document.createElement('div');
        status.className = 'bt-status';
        status.setAttribute('data-status', '');
        status.setAttribute('aria-live', 'polite');

        var nominate = document.createElement('div');
        nominate.className = 'bt-panel';
        var nominateTitle = document.createElement('h2');
        nominateTitle.textContent = config.i18n.missing;
        var nominateHelp = document.createElement('p');
        nominateHelp.textContent = config.i18n.nominateHelp;
        var form = document.createElement('form');
        form.className = 'bt-row';
        var input = document.createElement('input');
        input.type = 'text';
        input.maxLength = 100;
        input.required = true;
        input.placeholder = config.i18n.nominatePlaceholder;
        input.setAttribute('aria-label', config.i18n.nominatePlaceholder);
        var submit = document.createElement('button');
        submit.type = 'submit';
        submit.textContent = config.i18n.nominate;
        form.append(input, submit);
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            nominateArtist(input.value);
            input.value = '';
        });
        nominate.append(nominateTitle, nominateHelp, form);

        wrap.append(header, title, intro, gate, cityPanel, heading, list, status, nominate);
        root.append(wrap);
        renderGate();
    }

    function renderGate() {
        var gate = root.querySelector('[data-gate]');
        if (!gate) {
            return;
        }
        gate.textContent = '';
        if (!session) {
            var label = document.createElement('label');
            label.htmlFor = 'bt-fan-vote-email';
            label.textContent = config.i18n.emailLabel;
            var form = document.createElement('form');
            var email = document.createElement('input');
            email.type = 'email';
            email.id = 'bt-fan-vote-email';
            email.required = true;
            email.maxLength = 190;
            email.placeholder = config.i18n.emailPlaceholder;
            email.autocomplete = 'email';
            var checkLabel = document.createElement('label');
            checkLabel.className = 'bt-check';
            var check = document.createElement('input');
            check.type = 'checkbox';
            check.required = true;
            checkLabel.append(check, document.createTextNode(config.i18n.consent));
            var button = document.createElement('button');
            button.type = 'submit';
            button.textContent = config.i18n.continue;
            form.append(email, checkLabel, button);
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                startSession(email.value, check.checked);
            });
            gate.append(label, form);
            return;
        }

        var meta = document.createElement('p');
        meta.className = 'bt-meta';
        var strong = document.createElement('strong');
        strong.textContent = remainingText(session.votes_remaining);
        meta.append(strong, document.createTextNode(' ' + format(config.i18n.forEmail, [session.email])));
        var logout = document.createElement('button');
        logout.type = 'button';
        logout.className = 'bt-secondary';
        logout.textContent = config.i18n.logout;
        logout.addEventListener('click', function () {
            api(config.endpoints.logout, { method: 'POST', body: {} }).catch(function () {
                return null;
            }).then(function () {
                token = '';
                session = null;
                renderGate();
                syncButtons();
                setStatus('');
            });
        });
        gate.append(meta, logout);
        syncButtons();
    }

    function syncButtons() {
        var locked = !session || session.votes_remaining <= 0 || busy;
        root.querySelectorAll('[data-vote], [data-artists] ~ .bt-panel button[type="submit"]').forEach(function (button) {
            button.disabled = locked;
        });
        var nominateButton = root.querySelector('.bt-panel form.bt-row button');
        if (nominateButton) {
            nominateButton.disabled = locked;
        }
    }

    function renderBoard(payload) {
        var heading = root.querySelector('[data-heading]');
        var list = root.querySelector('[data-artists]');
        if (!heading || !list) {
            return;
        }
        heading.textContent = format(config.i18n.heading, [payload.city || city]);
        list.textContent = '';
        var artists = payload.artists || [];
        var max = 1;
        artists.forEach(function (artist) {
            max = Math.max(max, Number(artist.votes) || 0);
        });
        artists.forEach(function (artist, index) {
            var row = document.createElement('div');
            row.className = 'bt-artist';
            var rank = document.createElement('div');
            rank.className = 'bt-rank';
            rank.textContent = String(index + 1);
            var details = document.createElement('div');
            details.className = 'bt-details';
            var name = document.createElement('div');
            name.className = 'bt-name';
            name.textContent = artist.name || '';
            var genre = document.createElement('div');
            genre.className = 'bt-genre';
            genre.textContent = format(config.i18n.voteMeta, [artist.genre || '', String(artist.votes || 0)]);
            var bar = document.createElement('div');
            bar.className = 'bt-bar';
            var fill = document.createElement('span');
            fill.style.width = ((Number(artist.votes) || 0) / max * 100) + '%';
            bar.append(fill);
            details.append(name, genre, bar);
            var button = document.createElement('button');
            button.type = 'button';
            button.dataset.vote = String(artist.id);
            button.textContent = config.i18n.vote;
            button.addEventListener('click', function () {
                castVote(artist.id, artist.name);
            });
            row.append(rank, details, button);
            list.append(row);
        });
        syncButtons();
    }

    function loadBoard() {
        return api(withQuery(config.endpoints.leaderboard, { city: city })).then(function (payload) {
            renderBoard(payload);
        }).catch(function (error) {
            setStatus(error.message || config.i18n.failed);
        });
    }

    function remember(payload) {
        session = {
            email: payload.email,
            votes_remaining: Number(payload.votes_remaining),
            limit: Number(payload.limit || config.limit)
        };
        if (payload.token) {
            token = payload.token;
        }
        renderGate();
    }

    function applyRemaining(count) {
        if (!session) {
            return;
        }
        session.votes_remaining = count;
        renderGate();
    }

    function startSession(email, consent) {
        if (busy) {
            return;
        }
        busy = true;
        setStatus(config.i18n.working);
        api(config.endpoints.session, {
            method: 'POST',
            body: { email: email, consent: consent }
        }).then(function (payload) {
            remember(payload);
            setStatus(remainingText(session.votes_remaining));
        }).catch(function (error) {
            setStatus(error.message || config.i18n.failed);
        }).finally(function () {
            busy = false;
            syncButtons();
        });
    }

    function requireSession() {
        if (session) {
            return true;
        }
        setStatus(config.i18n.needEmail);
        var field = root.querySelector('#bt-fan-vote-email');
        if (field) {
            field.focus();
        }
        return false;
    }

    function castVote(artistId, artistName) {
        if (!requireSession() || busy || session.votes_remaining <= 0) {
            return;
        }
        busy = true;
        syncButtons();
        api(config.endpoints.vote, {
            method: 'POST',
            body: { artist_id: artistId, city: city }
        }).then(function (payload) {
            applyRemaining(Number(payload.votes_remaining));
            setStatus(format(config.i18n.voted, [payload.artist_name || artistName, payload.city || city]));
            return loadBoard();
        }).catch(function (error) {
            if (error.payload && error.payload.data && typeof error.payload.data.votes_remaining === 'number') {
                applyRemaining(error.payload.data.votes_remaining);
            }
            setStatus(error.message || config.i18n.failed);
        }).finally(function () {
            busy = false;
            syncButtons();
        });
    }

    function nominateArtist(name) {
        if (!requireSession() || busy || session.votes_remaining <= 0) {
            return;
        }
        busy = true;
        syncButtons();
        api(config.endpoints.nominate, {
            method: 'POST',
            body: { name: name, city: city }
        }).then(function (payload) {
            applyRemaining(Number(payload.votes_remaining));
            var template = payload.created ? config.i18n.nominated : config.i18n.existing;
            setStatus(format(template, [payload.artist_name || name, payload.city || city]));
            return loadBoard();
        }).catch(function (error) {
            if (error.payload && error.payload.data && typeof error.payload.data.votes_remaining === 'number') {
                applyRemaining(error.payload.data.votes_remaining);
            }
            setStatus(error.message || config.i18n.failed);
        }).finally(function () {
            busy = false;
            syncButtons();
        });
    }

    shell();
    loadBoard();
    api(config.endpoints.session).then(function (payload) {
        remember(payload);
    }).catch(function () {
        session = null;
        renderGate();
    });
}());
