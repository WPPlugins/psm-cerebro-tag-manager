/*
 * PSM Cerebro: the FAQ open listener.
 *
 * Added to the site's pages by the plugin, with wp_enqueue_script, only while
 * "Measure FAQ and drop down opens" is ticked. It turns a visitor opening an
 * FAQ into a select_content push to the dataLayer, with content_type faq and
 * the question as content_id, cut to the 100 characters GA4 keeps. A drop down
 * that is not an FAQ comes through as accordion. Only opens a visitor makes
 * count, and anything inside a navigation element is ignored. It sends
 * nothing anywhere itself: a Tag Manager tag listening for select_content does.
 *
 * The guard is the one the listener built into a container by PSM SEO Site
 * Console or Pods Cerebro uses, so the two never both run on one page.
 * Plain ES5, like the rest of what runs on visitors' pages.
 */
(function () {
  if (window.cerebroFaqListener) { return; }
  window.cerebroFaqListener = true;
  var d = document;
  function marked(el, sel) {
    var box = el.closest(sel);
    return !!box && box !== d.body && box !== d.documentElement;
  }
  function kind(el) {
    if (marked(el, "[class*=faq i], [id*=faq i], [itemtype*=FAQPage]")) { return "faq"; }
    if (el.tagName === "SUMMARY" || marked(el, "[class*=accordion i], [id*=accordion i]")) { return "accordion"; }
    return "";
  }
  function label(el) {
    return (el.textContent || "").replace(/\s+/g, " ").replace(/^ | $/g, "").slice(0, 100);
  }
  function send(type, text) {
    if (!type || !text) { return; }
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({ event: "select_content", content_type: type, content_id: text });
  }
  d.addEventListener("click", function (e) {
    var t = e.target;
    if (!t || !t.closest) { return; }
    var s = t.closest("summary");
    if (s && s.parentNode && s.parentNode.tagName === "DETAILS") {
      var box = s.parentNode, was = box.open;
      setTimeout(function () { if (!was && box.open) { send(kind(s), label(s)); } }, 0);
      return;
    }
    var b = t.closest("[aria-expanded]");
    if (!b || b.closest("nav, [role=navigation], [role=menu], [role=menubar]")) { return; }
    var k = kind(b);
    if (!k) { return; }
    var before = b.getAttribute("aria-expanded");
    setTimeout(function () {
      if (before !== "true" && b.getAttribute("aria-expanded") === "true") { send(k, label(b)); }
    }, 0);
  }, true);
})();
