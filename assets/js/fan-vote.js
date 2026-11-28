(function () {
    var root = document.querySelector('[data-bt-fan-vote]');
    var config = window.btFanVote;
    if (!root || !config || !config.endpoints) {
        return;
    }

    var token = '';
    var session = null;
    var pending = null;
    var busy = false;
    var resendTimer = null;

    function format(template, values) {
        return String(template).replace(/%(\d+)\$s/g, function (_, index) {
            var value = values[Number(index) - 1];
            return value === undefined || value === null ? '' : String(value);
        });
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
            cache: 'no-store',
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

    function pageUrl() {
        var url = new URL(window.location.href);
        ['bt_fv_token', 'bt_fv_link', 'bt_fv_verified'].forEach(function (key) {
            url.searchParams.delete(key);
        });
        return url.toString();
    }

    function stripVerifyParams() {
        if (!window.history || !window.history.replaceState) {
            return;
        }
        var current = new URL(window.location.href);
        var dirty = false;
        ['bt_fv_token', 'bt_fv_link', 'bt_fv_verified'].forEach(function (key) {
            if (current.searchParams.has(key)) {
                dirty = true;
                current.searchParams.delete(key);
            }
        });
        if (dirty) {
            window.history.replaceState({}, '', current.toString());
        }
    }

    function setStatus(message) {
        var status = root.querySelector('[data-status]');
        if (status) {
            status.textContent = message || '';
        }
    }

    function shell() {
        root.textContent = '';
        var layout = document.createElement('div');
        layout.className = 'bt-fan-vote-layout';

        var introCol = document.createElement('div');
        introCol.className = 'bt-fan-vote-intro';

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

        var status = document.createElement('p');
        status.className = 'bt-status';
        status.setAttribute('data-status', '');
        status.setAttribute('aria-live', 'polite');

        introCol.append(title, intro, gate, status);

        var boardCol = document.createElement('div');
        boardCol.className = 'bt-fan-vote-board';

        var heading = document.createElement('h3');
        heading.setAttribute('data-heading', '');
        heading.textContent = config.i18n.heading;
        var list = document.createElement('div');
        list.setAttribute('data-artists', '');

        var nominate = document.createElement('div');
        nominate.className = 'bt-panel';
        var nominateTitle = document.createElement('h3');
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

        boardCol.append(heading, list, nominate);
        layout.append(introCol, boardCol);
        root.append(layout);
        renderGate();
    }

    function renderGate() {
        var gate = root.querySelector('[data-gate]');
        if (!gate) {
            return;
        }
        gate.textContent = '';
        if (!session && pending) {
            renderInbox(gate);
            return;
        }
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
                pending = null;
                renderGate();
                syncButtons();
                setStatus('');
            });
        });
        gate.append(meta, renderYourVotes(session.your_votes || []), logout);
        syncButtons();
    }

    function renderYourVotes(rows) {
        var wrap = document.createElement('div');
        wrap.className = 'bt-your-votes';
        var label = document.createElement('p');
        label.className = 'bt-your-votes-label';
        label.textContent = config.i18n.yourVotes;
        wrap.append(label);
        if (!rows || !rows.length) {
            var empty = document.createElement('p');
            empty.className = 'bt-your-votes-empty';
            empty.textContent = config.i18n.noVotesYet;
            wrap.append(empty);
            return wrap;
        }
        var list = document.createElement('ul');
        rows.forEach(function (row) {
            var item = document.createElement('li');
            var name = row.hidden ? config.i18n.hiddenArtist : (row.name || config.i18n.hiddenArtist);
            item.textContent = format(config.i18n.voteLine, [name, String(row.votes || 0)]);
            if (row.nominated) {
                var mark = document.createElement('span');
                mark.className = 'bt-nominated';
                mark.textContent = ' ' + config.i18n.nominatedMark;
                item.append(mark);
            }
            list.append(item);
        });
        wrap.append(list);
        return wrap;
    }

    function refreshMine() {
        return api(config.endpoints.session).then(function (payload) {
            if (!session || !payload || !payload.verified) {
                return null;
            }
            session.votes_remaining = Number(payload.votes_remaining);
            session.your_votes = payload.your_votes || [];
            renderGate();
            return payload;
        }).catch(function () {
            return null;
        });
    }

    function renderInbox(gate) {
        if (resendTimer) {
            clearInterval(resendTimer);
            resendTimer = null;
        }
        var title = document.createElement('h3');
        title.textContent = config.i18n.checkInbox;
        var help = document.createElement('p');
        help.textContent = format(config.i18n.checkInboxHelp, [pending.email]);
        var resend = document.createElement('button');
        resend.type = 'button';
        var wait = Number(pending.retryAfter) || 0;
        function paint() {
            if (wait > 0) {
                resend.disabled = true;
                resend.textContent = format(config.i18n.resendWait, [String(wait)]);
            } else {
                resend.disabled = false;
                resend.textContent = config.i18n.resend;
            }
        }
        paint();
        if (wait > 0) {
            resendTimer = setInterval(function () {
                wait -= 1;
                if (wait <= 0) {
                    clearInterval(resendTimer);
                    resendTimer = null;
                }
                paint();
            }, 1000);
        }
        resend.addEventListener('click', function () {
            startSession(pending.email, true);
        });
        var different = document.createElement('button');
        different.type = 'button';
        different.className = 'bt-secondary';
        different.textContent = config.i18n.differentEmail;
        different.addEventListener('click', function () {
            pending = null;
            renderGate();
        });
        gate.append(title, help, resend, different);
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
        heading.textContent = config.i18n.heading;
        list.textContent = '';
        var artists = payload.artists || [];
        var max = 1;
        artists.forEach(function (artist) {
            max = Math.max(max, Number(artist.votes) || 0);
        });
        artists.forEach(function (artist, index) {
            var row = document.createElement('div');
            row.className = 'bt-artist';
            var details = document.createElement('div');
            details.className = 'bt-details';
            var nameRow = document.createElement('div');
            nameRow.className = 'bt-name-row';
            var rank = document.createElement('span');
            rank.className = 'bt-rank';
            rank.textContent = String(index + 1);
            var name = document.createElement('h4');
            name.className = 'bt-name';
            name.textContent = artist.name || '';
            nameRow.append(rank, name);
            var votes = Number(artist.votes) || 0;
            var count = document.createElement('p');
            count.className = 'bt-votes';
            count.textContent = votes === 1
                ? config.i18n.voteCount
                : format(config.i18n.votesCount, [String(votes)]);
            var bar = document.createElement('div');
            bar.className = 'bt-bar';
            var fill = document.createElement('span');
            fill.style.width = (votes / max * 100) + '%';
            bar.append(fill);
            details.append(nameRow, count, bar);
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
        return api(config.endpoints.leaderboard).then(function (payload) {
            renderBoard(payload);
        }).catch(function (error) {
            setStatus(error.message || config.i18n.failed);
        });
    }

    function remember(payload) {
        if (!payload || !payload.verified) {
            return;
        }
        pending = null;
        session = {
            email: payload.email,
            votes_remaining: Number(payload.votes_remaining),
            limit: Number(payload.limit || config.limit),
            verified: true,
            your_votes: payload.your_votes || []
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
            body: { email: email, consent: consent, return_url: pageUrl() }
        }).then(function (payload) {
            if (payload.status === 'check_inbox') {
                pending = {
                    email: email,
                    retryAfter: Number(payload.retry_after) || 60
                };
                session = null;
                token = '';
                renderGate();
                setStatus('');
                return;
            }
            remember(payload);
            if (session) {
                setStatus(remainingText(session.votes_remaining));
            }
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
            body: { artist_id: artistId }
        }).then(function (payload) {
            applyRemaining(Number(payload.votes_remaining));
            setStatus(format(config.i18n.voted, [payload.artist_name || artistName]));
            return refreshMine().then(function () {
                return loadBoard();
            });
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
            body: { name: name }
        }).then(function (payload) {
            applyRemaining(Number(payload.votes_remaining));
            var template = payload.created ? config.i18n.nominated : config.i18n.existing;
            setStatus(format(template, [payload.artist_name || name]));
            return refreshMine().then(function () {
                return loadBoard();
            });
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

    var linkProblem = new URLSearchParams(window.location.search).get('bt_fv_link');
    shell();
    loadBoard();
    stripVerifyParams();
    if (linkProblem) {
        setStatus(config.i18n.linkInvalid);
    }
    api(config.endpoints.session).then(function (payload) {
        remember(payload);
    }).catch(function () {
        session = null;
        renderGate();
    });
}());
