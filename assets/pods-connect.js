/*
 * Pods Connect: Connect Google with no keys, for the WordPress dashboard.
 *
 * Shared, line for line, by PSM SEO Site Console and PSM Cerebro: Tag Manager.
 * Each plugin hands init() its own settings: the Pods Console app's public
 * client id, the permissions it needs, its own REST address and nonce.
 *
 * The round trip, all in the browser:
 *   1. Connect Google keeps a random code in this tab's session storage and
 *      sends the page to Google's sign in, asking Google to return the pass
 *      to the Pods sign in page with the code and this page's address.
 *   2. That page (planetsocialmarketing.com/pods-connect/) asks the person to
 *      confirm this dashboard's address, then comes back here with the pass
 *      after the # of the address, which browsers never send to a server.
 *   3. Here the address is wiped at once, the code is matched (a pass that
 *      this tab did not ask for is ignored), and the pass goes to this site's
 *      own REST route, which checks with Google that it was made for Pods and
 *      keeps it encrypted until it runs out, about an hour later.
 *
 * Plain ES5 style script. Attaches PodsConnect to window once, whichever
 * plugin loads first; the copies are the same file.
 */
(function (w, d) {
  'use strict';
  if (w.PodsConnect) {
    return;
  }

  function here() {
    return w.location.origin + w.location.pathname + w.location.search;
  }

  function code() {
    var c = w.crypto || w.msCrypto;
    if (!c || typeof c.getRandomValues !== 'function') {
      return '';
    }
    var a = new Uint8Array(16);
    c.getRandomValues(a);
    var s = '';
    for (var i = 0; i < a.length; i++) {
      s += ('0' + a[i].toString(16)).slice(-2);
    }
    return s;
  }

  function b64url(s) {
    return w.btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }

  function keep(key, value) {
    try {
      if (value === null) {
        w.sessionStorage.removeItem(key);
      } else {
        w.sessionStorage.setItem(key, value);
      }
      return true;
    } catch (e) {
      return false;
    }
  }

  function kept(key) {
    try {
      return w.sessionStorage.getItem(key) || '';
    } catch (e) {
      return '';
    }
  }

  /* A message in the card the button lives in, or at the top of the screen. */
  function say(c, text, bad) {
    var box = d.getElementById(c.button + '-say');
    if (!box) {
      box = d.createElement('div');
      box.id = c.button + '-say';
      var host = d.getElementById(c.card) || d.querySelector('.wrap') || d.body;
      host.insertBefore(box, host.firstChild);
    }
    box.className = 'notice inline ' + (bad ? 'notice-error' : 'notice-info');
    box.setAttribute('role', bad ? 'alert' : 'status');
    box.textContent = '';
    var p = d.createElement('p');
    p.textContent = text;
    box.appendChild(p);
  }

  function start(c) {
    var n = code();
    if (!n || !keep(c.key, n)) {
      say(c, c.text.storage, true);
      return;
    }
    var q = [
      'client_id=' + encodeURIComponent(c.clientId),
      'redirect_uri=' + encodeURIComponent(c.relay),
      'response_type=token',
      'scope=' + encodeURIComponent(c.scope),
      'state=' + encodeURIComponent('w1.' + n + '.' + b64url(here())),
      'include_granted_scopes=true',
      'prompt=select_account'
    ];
    w.location.assign(c.authUrl + '?' + q.join('&'));
  }

  /* Coming back from the sign in page. Runs before anything else reads the
     address, and wipes the pass from it whatever happens next. */
  function back(c) {
    var raw = String(w.location.hash || '').slice(1);
    if (raw.indexOf('pods_google') !== 0) {
      return;
    }
    try {
      w.history.replaceState(null, '', here());
    } catch (e) {
      w.location.hash = '';
    }
    var p = new w.URLSearchParams(raw);
    var mine = kept(c.key);
    keep(c.key, null);
    if (!mine || p.get('n') !== mine) {
      say(c, c.text.notMine, true);
      return;
    }
    if (p.has('pods_google_error')) {
      say(c, p.get('pods_google_error') === 'access_denied' ? c.text.denied : c.text.failed, true);
      return;
    }
    var token = p.get('access_token') || '';
    if (!token) {
      say(c, c.text.failed, true);
      return;
    }
    say(c, c.text.saving, false);
    var x = new w.XMLHttpRequest();
    x.open('POST', c.rest);
    x.setRequestHeader('Content-Type', 'application/json');
    x.setRequestHeader('X-WP-Nonce', c.nonce);
    x.onload = function () {
      var r = {};
      try {
        r = JSON.parse(x.responseText);
      } catch (e) {
        r = {};
      }
      if (x.status === 200 && r && r.ok) {
        try {
          w.history.replaceState(null, '', here() + '#' + c.card);
        } catch (e) { /* the reload still shows the new state */ }
        w.location.reload();
        return;
      }
      say(c, (r && typeof r.message === 'string' && r.message) ? r.message : c.text.failed, true);
    };
    x.onerror = function () {
      say(c, c.text.failed, true);
    };
    x.send(JSON.stringify({ access_token: token }));
    token = '';
  }

  function init(c) {
    if (!c || !c.clientId || !c.relay || !c.authUrl || !c.rest) {
      return;
    }
    back(c);
    var wire = function () {
      var b = d.getElementById(c.button);
      if (b) {
        b.addEventListener('click', function (e) {
          e.preventDefault();
          start(c);
        });
      }
    };
    if (d.readyState === 'loading') {
      d.addEventListener('DOMContentLoaded', wire);
    } else {
      wire();
    }
  }

  w.PodsConnect = { init: init };
}(window, document));
