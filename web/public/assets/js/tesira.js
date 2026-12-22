/*
 * Tesira-Verbindung im Browser (ohne Frameworks, ES5 für alte Geräte).
 * Spricht per WebSocket mit der PHP-Brücke unter /ws.
 */
(function (global) {
    'use strict';

    var PING = 15000;      // so oft nachfragen, ob die Brücke noch da ist
    var ANSWER = 8000;     // so lange auf die Antwort warten, dann gilt die Verbindung als tot

    function key(tag, attr, index) {
        return tag + '|' + attr + '|' + (index === undefined || index === null ? '' : String(index));
    }

    function TesiraConnection(url) {
        this.url = url || global.TESIRA_WS_URL || ((location.protocol === 'https:' ? 'wss://' : 'ws://') + location.host + '/ws');
        this.ws = null;
        this.open = false;
        this.tesiraConnected = false;
        this.subs = {};          // key => {tag, attr, index, rate, listeners: [], value}
        this.pending = {};       // id => callback
        this.nextId = 1;
        this.statusListeners = [];
        this.errorListeners = [];
        this.retryDelay = 1000;
        this.lastHeard = 0;      // letzte Nachricht der Brücke
        this.pingAt = 0;
        this.connect();

        var self = this;
        setInterval(function () { self.checkAlive(); }, PING);
        // Tablet aufgewacht oder Netz wieder da: sofort prüfen statt auf den Takt zu warten
        document.addEventListener('visibilitychange', function () { if (!document.hidden) { self.checkAlive(); } });
        global.addEventListener('online', function () { self.checkAlive(); });
    }

    TesiraConnection.prototype.checkAlive = function () {
        var self = this, ws = this.ws, now = Date.now();
        if (!this.open || now < this.pingAt + ANSWER) { return; }
        this.pingAt = now;
        this.sendJson({ type: 'ping' });
        setTimeout(function () {
            if (self.ws === ws && self.lastHeard < now) { self.lost(ws); }
        }, ANSWER);
    };

    /** Verbindung aufgeben und neu aufbauen. Auf das Schließen eines toten Sockets warten Browser zu lange. */
    TesiraConnection.prototype.lost = function (ws) {
        if (this.ws !== ws) { return; }
        ws.onopen = ws.onmessage = ws.onclose = null;
        try { ws.close(); } catch (e) { /* schon zu */ }
        this.ws = null;
        this.open = false;
        this.tesiraConnected = false;
        this.emitStatus();
        var pending = this.pending;
        this.pending = {};
        for (var id in pending) {
            if (pending.hasOwnProperty(id)) { pending[id](false, null, tr('Verbindung zur Brücke getrennt')); }
        }
        this.scheduleReconnect();
    };

    TesiraConnection.prototype.connect = function () {
        var self = this;
        var ws;
        try {
            ws = new WebSocket(this.url);
        } catch (e) {
            this.scheduleReconnect();
            return;
        }
        this.ws = ws;
        ws.onopen = function () {
            self.open = true;
            self.lastHeard = Date.now();
            self.retryDelay = 1000;
            for (var k in self.subs) {
                if (self.subs.hasOwnProperty(k)) {
                    self.sendSubscribe(self.subs[k]);
                }
            }
            self.emitStatus();
        };
        ws.onmessage = function (ev) {
            var msg;
            self.lastHeard = Date.now();
            try { msg = JSON.parse(ev.data); } catch (e) { return; }
            self.handle(msg);
        };
        ws.onclose = function () { self.lost(ws); };
        ws.onerror = function () { /* onclose folgt */ };
    };

    TesiraConnection.prototype.scheduleReconnect = function () {
        var self = this;
        setTimeout(function () { self.connect(); }, this.retryDelay);
        this.retryDelay = Math.min(this.retryDelay * 2, 10000);
    };

    TesiraConnection.prototype.handle = function (msg) {
        var i;
        if (!msg) { return; }
        if (msg.type === 'status') {
            this.tesiraConnected = !!msg.connected;
            this.configured = msg.configured !== false;
            this.host = msg.host;
            this.emitStatus();
        } else if (msg.type === 'value') {
            var s = this.subs[msg.key];
            if (s) {
                s.value = msg.value;
                this.publish(s);
            }
        } else if (msg.type === 'result') {
            var cb = this.pending[msg.id];
            if (cb) {
                delete this.pending[msg.id];
                cb(msg.ok, msg.value, msg.line);
            }
        } else if (msg.type === 'error') {
            for (i = 0; i < this.errorListeners.length; i++) {
                this.errorListeners[i](msg.message, msg.key);
            }
        }
    };

    /** Zuletzt gemeldeten Wert an alle Beobachter geben (null = unbekannt) */
    TesiraConnection.prototype.publish = function (s) {
        var list = s.listeners.slice();
        for (var i = 0; i < list.length; i++) { list[i](s.value); }
    };

    /** Verbindungszustand: {state: 'off'|'warn'|'on', text, configured} */
    TesiraConnection.prototype.status = function () {
        var configured = !this.open || this.configured !== false, host = this.host || '';
        return {
            state: !this.open ? 'off' : configured && this.tesiraConnected ? 'on' : 'warn',
            text: !this.open ? tr('Brücke nicht erreichbar') : !configured ? tr('Tesira-IP nicht eingestellt')
                : this.tesiraConnected ? tr('Verbunden mit {0}', host) : tr('Warte auf Tesira {0}', host),
            configured: configured
        };
    };

    TesiraConnection.prototype.emitStatus = function () {
        var st = this.status();
        for (var i = 0; i < this.statusListeners.length; i++) { this.statusListeners[i](st.state, st.text, st); }
    };

    /** fn(state, text, status) sofort und bei jeder Änderung */
    TesiraConnection.prototype.onStatus = function (fn) {
        this.statusListeners.push(fn);
        var st = this.status();
        fn(st.state, st.text, st);
    };

    TesiraConnection.prototype.onError = function (fn) {
        this.errorListeners.push(fn);
    };

    TesiraConnection.prototype.sendJson = function (obj) {
        if (this.ws && this.open) {
            this.ws.send(JSON.stringify(obj));
            return true;
        }
        return false;
    };

    TesiraConnection.prototype.sendSubscribe = function (s) {
        var m = { type: 'subscribe', tag: s.tag, attr: s.attr, index: s.index };
        if (s.rate) { m.rate = s.rate; }
        if (s.poll) { m.poll = s.poll; }
        this.sendJson(m);
    };

    /**
     * Werte eines Attributs beobachten. Gibt eine Abmeldefunktion zurück.
     * poll (true oder Sekunden): Attribut ohne Abo, die Brücke fragt es regelmäßig ab.
     */
    TesiraConnection.prototype.subscribe = function (tag, attr, index, listener, rate, poll) {
        var k = key(tag, attr, index);
        var s = this.subs[k];
        var self = this;
        if (!s) {
            s = this.subs[k] = { tag: tag, attr: attr, index: String(index || ''), rate: rate, poll: poll, listeners: [], value: null };
            this.sendSubscribe(s);
        } else if (s.value !== null) {
            listener(s.value);
        }
        s.listeners.push(listener);
        return function () {
            var idx = s.listeners.indexOf(listener);
            if (idx >= 0) { s.listeners.splice(idx, 1); }
            if (!s.listeners.length && self.subs[k] === s) {
                delete self.subs[k];
                self.sendJson({ type: 'unsubscribe', tag: tag, attr: attr, index: s.index });
            }
        };
    };

    TesiraConnection.prototype.request = function (obj, cb) {
        if (cb) {
            obj.id = this.nextId++;
            this.pending[obj.id] = cb;
        }
        if (!this.sendJson(obj) && cb) {
            delete this.pending[obj.id];
            cb(false, null, tr('Keine Verbindung zur Brücke'));
        }
    };

    /**
     * Wert setzen. Schlägt das fehl, bekommen alle Beobachter wieder den letzten Wert des Tesira:
     * Sonst zeigte z. B. eine Mute-Taste "stumm", obwohl der Kanal offen ist.
     */
    TesiraConnection.prototype.set = function (tag, attr, index, value, cb) {
        var self = this, k = key(tag, attr, index);
        this.request({ type: 'set', tag: tag, attr: attr, index: String(index || ''), value: value }, function (ok, v, line) {
            if (!ok && self.subs[k]) { self.publish(self.subs[k]); }
            if (cb) { cb(ok, v, line); }
        });
    };

    /** Preset aufrufen, nach Nummer oder Name */
    TesiraConnection.prototype.preset = function (id, name, cb) {
        this.request(id > 0 ? { type: 'preset', preset: id } : { type: 'preset', name: name }, cb);
    };

    TesiraConnection.prototype.get = function (tag, attr, index, cb) {
        this.request({ type: 'get', tag: tag, attr: attr, index: String(index || '') }, cb);
    };

    TesiraConnection.prototype.raw = function (cmd, cb) {
        this.request({ type: 'raw', cmd: cmd }, cb);
    };

    global.TesiraConnection = TesiraConnection;
})(window);
