/*
 * Tesira-Verbindung im Browser (ohne Frameworks, ES5 für alte Geräte).
 * Spricht per WebSocket mit der PHP-Brücke unter /ws.
 */
(function (global) {
    'use strict';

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
        this.connect();
    }

    TesiraConnection.key = key;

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
            try { msg = JSON.parse(ev.data); } catch (e) { return; }
            self.handle(msg);
        };
        ws.onclose = function () {
            self.open = false;
            self.tesiraConnected = false;
            self.ws = null;
            self.emitStatus();
            for (var id in self.pending) {
                if (self.pending.hasOwnProperty(id)) {
                    self.pending[id](false, null, tr('Verbindung zur Brücke getrennt'));
                }
            }
            self.pending = {};
            self.scheduleReconnect();
        };
        ws.onerror = function () { /* onclose folgt */ };
    };

    TesiraConnection.prototype.scheduleReconnect = function () {
        var self = this;
        setTimeout(function () { self.connect(); }, this.retryDelay);
        this.retryDelay = Math.min(this.retryDelay * 2, 10000);
    };

    TesiraConnection.prototype.handle = function (msg) {
        var i;
        if (msg.type === 'status') {
            this.tesiraConnected = !!msg.connected;
            this.configured = msg.configured !== false;
            this.host = msg.host;
            this.emitStatus();
        } else if (msg.type === 'value') {
            var s = this.subs[msg.key];
            if (s) {
                s.value = msg.value;
                for (i = 0; i < s.listeners.length; i++) {
                    s.listeners[i](msg.value);
                }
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

    TesiraConnection.prototype.emitStatus = function () {
        for (var i = 0; i < this.statusListeners.length; i++) {
            this.statusListeners[i](this.open, this.tesiraConnected, this.host, this.configured);
        }
    };

    TesiraConnection.prototype.onStatus = function (fn) {
        this.statusListeners.push(fn);
        fn(this.open, this.tesiraConnected, this.host, this.configured);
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
            if (!s.listeners.length) {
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

    TesiraConnection.prototype.set = function (tag, attr, index, value, cb) {
        this.request({ type: 'set', tag: tag, attr: attr, index: String(index || ''), value: value }, cb);
    };

    TesiraConnection.prototype.get = function (tag, attr, index, cb) {
        this.request({ type: 'get', tag: tag, attr: attr, index: String(index || '') }, cb);
    };

    TesiraConnection.prototype.raw = function (cmd, cb) {
        this.request({ type: 'raw', cmd: cmd }, cb);
    };

    global.TesiraConnection = TesiraConnection;
})(window);
