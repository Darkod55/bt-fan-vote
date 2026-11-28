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
    var toastTimer = null;
    var suggestTimer = null;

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

        var shareHost = document.createElement('div');
        shareHost.setAttribute('data-share', '');

        var status = document.createElement('p');
        status.className = 'bt-status';
        status.setAttribute('data-status', '');
        status.setAttribute('aria-live', 'polite');

        introCol.append(title, intro, gate, shareHost, status);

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
        var live = document.createElement('div');
        live.className = 'bt-suggest';
        live.setAttribute('data-suggest', '');
        form.append(input, submit);
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            nominateArtist(input.value, false);
        });
        input.addEventListener('input', function () {
            if (suggestTimer) {
                clearTimeout(suggestTimer);
            }
            var typed = input.value;
            suggestTimer = setTimeout(function () {
                loadSuggestions(typed);
            }, 300);
        });
        nominate.append(nominateTitle, nominateHelp, form, live);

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
            renderShare();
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
        renderShare();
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
            item.textContent = Number(row.votes) > 0
                ? format(config.i18n.voteLine, [name, String(row.votes)])
                : name;
            if (row.review) {
                var waiting = document.createElement('span');
                waiting.className = 'bt-review';
                waiting.textContent = ' ' + config.i18n.waitingMark;
                item.append(waiting);
            } else if (row.nominated) {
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
        renderShare();
    }

    function shareTemplate() {
        var fromRoot = root.getAttribute('data-share-template');
        if (fromRoot) {
            return fromRoot;
        }
        if (config.shareTemplate) {
            return config.shareTemplate;
        }
        return "I voted for %1$s in Black Tartan's You Pick The Lineup. Pick yours: %2$s";
    }

    function shareNames(rows) {
        var names = [];
        (rows || []).forEach(function (row) {
            if (row.hidden || row.review || Number(row.votes) === 0) {
                return;
            }
            var name = String(row.name || '').trim();
            if (name) {
                names.push(name);
            }
        });
        return names;
    }

    // Same join as BlackTartan\FanVote\Frontend\ShareText::join().
    function joinNames(names) {
        if (names.length === 0) {
            return '';
        }
        if (names.length === 1) {
            return names[0];
        }
        if (names.length === 2) {
            return names[0] + ' and ' + names[1];
        }
        return names.slice(0, -1).join(', ') + ' and ' + names[names.length - 1];
    }

    function shareMessage() {
        if (!session) {
            return '';
        }
        var joined = joinNames(shareNames(session.your_votes || []));
        if (!joined) {
            return '';
        }
        return format(shareTemplate(), [joined, pageUrl()]);
    }

    function renderShare() {
        var host = root.querySelector('[data-share]');
        if (!host) {
            return;
        }
        host.textContent = '';
        var text = shareMessage();
        if (!text) {
            return;
        }
        var region = document.createElement('div');
        region.className = 'bt-share';
        region.setAttribute('data-share-template', shareTemplate());
        var label = document.createElement('p');
        label.className = 'bt-share-label';
        label.textContent = config.i18n.shareHeading;
        var actions = document.createElement('div');
        actions.className = 'bt-share-actions';
        actions.append(
            shareButton('facebook', config.i18n.shareFacebook, config.i18n.shareFacebookLabel, function () {
                shareOffsite('https://www.facebook.com/sharer.php?u=' + encodeURIComponent(pageUrl()));
            }),
            shareButton('linkedin', config.i18n.shareLinkedIn, config.i18n.shareLinkedInLabel, function () {
                shareOffsite('https://www.linkedin.com/sharing/share-offsite/?url=' + encodeURIComponent(pageUrl()));
            }),
            shareButton('instagram', config.i18n.shareInstagram, config.i18n.shareInstagramLabel, shareInstagram)
        );
        if (navigator.share) {
            actions.append(shareButton('share', config.i18n.shareNative, config.i18n.shareNativeLabel, shareNative));
        }
        actions.append(shareButton('copy', config.i18n.shareCopy, config.i18n.shareCopyLabel, function () {
            clearToast();
            var message = shareMessage();
            copyText(message).then(function (ok) {
                toast(ok ? config.i18n.shareCopiedToast : config.i18n.shareCopyFailed);
            });
        }));
        var live = document.createElement('p');
        live.className = 'bt-share-toast';
        live.setAttribute('data-share-toast', '');
        live.setAttribute('aria-live', 'polite');
        region.append(label, actions, live);
        host.append(region);
    }

    function shareButton(iconName, text, label, onClick) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'bt-secondary';
        button.setAttribute('aria-label', label || text);
        button.append(shareIcon(iconName), document.createTextNode(text));
        button.addEventListener('click', onClick);
        return button;
    }

    function shareIcon(name) {
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        var paths = {
            facebook: '<path fill="currentColor" d="M14 9h3V6h-3c-1.7 0-3 1.3-3 3v2H8v3h3v7h3v-7h2.6l.4-3H14V9z"/>',
            linkedin: '<path fill="currentColor" d="M6.5 9H3.8v12h2.7V9zM5.1 3.5C4.1 3.5 3.3 4.3 3.3 5.3S4.1 7.1 5.1 7.1 6.9 6.3 6.9 5.3 6.1 3.5 5.1 3.5zM20.2 13.5c0-2.5-1.3-3.7-3.1-3.7-1.4 0-2.1.8-2.5 1.3V9.1h-2.7c0 1.8 0 11.9 0 11.9h2.7v-6.6c0-.3 0-.7.1-.9.3-.7.9-1.4 1.9-1.4 1.4 0 1.9 1 1.9 2.6v6.3h2.7v-6.5z"/>',
            instagram: '<rect x="4" y="4" width="16" height="16" rx="4" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3.5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="16.5" cy="7.5" r="1" fill="currentColor"/>',
            share: '<path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M12 15V4M8 8l4-4 4 4M6 13v5a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-5"/>',
            copy: '<rect x="8" y="8" width="11" height="11" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path fill="none" stroke="currentColor" stroke-width="2" d="M6 16H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>'
        };
        svg.innerHTML = paths[name] || '';
        return svg;
    }

    function isNarrow() {
        return window.matchMedia('(max-width: 782px)').matches;
    }

    function clearToast() {
        if (toastTimer) {
            clearTimeout(toastTimer);
            toastTimer = null;
        }
        var live = root.querySelector('[data-share-toast]');
        if (live) {
            live.textContent = '';
        }
    }

    function shareOffsite(url) {
        clearToast();
        var message = shareMessage();
        var pendingCopy = copyText(message);
        var popup = window.open(url, 'bt-fan-vote-share', 'width=600,height=640');
        if (popup) {
            popup.opener = null;
        } else {
            var tab = window.open(url, '_blank', 'noopener,noreferrer');
            if (tab) {
                tab.opener = null;
            }
        }
        pendingCopy.then(function (ok) {
            toast(ok ? config.i18n.sharePasteToast : config.i18n.shareCopyFailed);
        });
    }

    function shareInstagram() {
        clearToast();
        var message = shareMessage();
        if (isNarrow() && navigator.share) {
            navigator.share({
                title: config.i18n.shareTitle,
                text: message,
                url: pageUrl()
            }).catch(function (error) {
                if (error && error.name === 'AbortError') {
                    return;
                }
                copyText(message).then(function (ok) {
                    toast(ok ? config.i18n.shareInstagramToast : config.i18n.shareCopyFailed);
                });
            });
            return;
        }
        copyText(message).then(function (ok) {
            toast(ok ? config.i18n.shareInstagramToast : config.i18n.shareCopyFailed);
        });
    }

    function shareNative() {
        clearToast();
        var message = shareMessage();
        if (!navigator.share) {
            return;
        }
        navigator.share({
            title: config.i18n.shareTitle,
            text: message,
            url: pageUrl()
        }).catch(function (error) {
            if (error && error.name === 'AbortError') {
                return;
            }
            copyText(message).then(function (ok) {
                toast(ok ? config.i18n.shareCopiedToast : config.i18n.shareCopyFailed);
            });
        });
    }

    function copyText(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(text).then(function () {
                return true;
            }).catch(function () {
                return copyFallback(text);
            });
        }
        return copyFallback(text);
    }

    function copyFallback(text) {
        return new Promise(function (resolve) {
            var area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.top = '0';
            area.style.left = '-9999px';
            document.body.append(area);
            area.select();
            var ok = false;
            try {
                ok = document.execCommand('copy');
            } catch (error) {
                ok = false;
            }
            area.remove();
            resolve(ok);
        });
    }

    function toast(message) {
        var live = root.querySelector('[data-share-toast]');
        if (!live) {
            return;
        }
        live.textContent = message || '';
        if (toastTimer) {
            clearTimeout(toastTimer);
        }
        toastTimer = setTimeout(function () {
            live.textContent = '';
        }, 4000);
    }

    function syncButtons() {
        var locked = !session || session.votes_remaining <= 0 || busy;
        root.querySelectorAll('[data-vote]').forEach(function (button) {
            button.disabled = locked;
        });
        var nominateButton = root.querySelector('.bt-panel form.bt-row button');
        if (nominateButton) {
            nominateButton.disabled = !session || busy;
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

    function loadSuggestions(typed) {
        var box = root.querySelector('[data-suggest]');
        if (!box) {
            return;
        }
        var query = String(typed || '').trim();
        if (query.length < 2) {
            box.textContent = '';
            return;
        }
        var url = config.endpoints.suggest + (config.endpoints.suggest.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(query);
        api(url).then(function (payload) {
            if (root.querySelector('.bt-row input') && root.querySelector('.bt-row input').value.trim() !== query) {
                return;
            }
            renderLiveSuggestions(box, payload.suggestions || []);
        }).catch(function () {
            box.textContent = '';
        });
    }

    function renderLiveSuggestions(box, suggestions) {
        box.textContent = '';
        suggestions.forEach(function (item) {
            if (!item || !item.name) {
                return;
            }
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'bt-secondary';
            button.textContent = item.name;
            button.addEventListener('click', function () {
                box.textContent = '';
                castVote(item.id, item.name);
            });
            box.append(button);
        });
    }

    function showDidYouMean(typed, suggestions) {
        var box = root.querySelector('[data-suggest]');
        if (!box) {
            return;
        }
        box.textContent = '';
        var label = document.createElement('p');
        label.className = 'bt-suggest-label';
        label.textContent = config.i18n.didYouMean;
        box.append(label);
        suggestions.forEach(function (item) {
            var yes = document.createElement('button');
            yes.type = 'button';
            yes.className = 'bt-secondary';
            yes.textContent = format(config.i18n.voteFor, [item.name]);
            yes.addEventListener('click', function () {
                box.textContent = '';
                if (item.status === 'review') {
                    nominateArtist(item.name, true);
                    return;
                }
                castVote(item.id, item.name);
            });
            box.append(yes);
        });
        var no = document.createElement('button');
        no.type = 'button';
        no.className = 'bt-secondary';
        no.textContent = format(config.i18n.nominateAnyway, [typed]);
        no.addEventListener('click', function () {
            box.textContent = '';
            nominateArtist(typed, true);
        });
        box.append(no);
    }

    function nominateArtist(name, confirm) {
        if (!requireSession() || busy || session.votes_remaining <= 0) {
            return;
        }
        busy = true;
        syncButtons();
        api(config.endpoints.nominate, {
            method: 'POST',
            body: { name: name, return_url: pageUrl(), confirm: confirm === true }
        }).then(function (payload) {
            if (payload.suggestions && payload.suggestions.length && !confirm) {
                applyRemaining(Number(payload.votes_remaining));
                showDidYouMean(name, payload.suggestions);
                setStatus('');
                return null;
            }
            var field = root.querySelector('.bt-row input');
            if (field) {
                field.value = '';
            }
            var box = root.querySelector('[data-suggest]');
            if (box) {
                box.textContent = '';
            }
            applyRemaining(Number(payload.votes_remaining));
            var template = config.i18n.existing;
            if (payload.review && payload.created) {
                template = config.i18n.submitted;
            } else if (payload.review) {
                template = config.i18n.waiting;
            } else if (payload.created) {
                template = config.i18n.nominated;
            }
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
