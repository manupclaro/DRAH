(function () {
  var campos = Array.prototype.slice.call(document.querySelectorAll('.codigo input'));
  if (!campos.length) return;
  campos.forEach(function (c, i) {
    c.addEventListener('input', function () {
      c.value = c.value.replace(/\D/g, '').slice(0, 1);
      if (c.value && campos[i + 1]) campos[i + 1].focus();
    });
    c.addEventListener('keydown', function (e) {
      if (e.key === 'Backspace' && !c.value && campos[i - 1]) campos[i - 1].focus();
    });
    c.addEventListener('paste', function (e) {
      var t = ((e.clipboardData || window.clipboardData).getData('text') || '').replace(/\D/g, '').slice(0, 6);
      if (!t) return;
      e.preventDefault();
      t.split('').forEach(function (ch, k) { if (campos[k]) campos[k].value = ch; });
      campos[Math.min(t.length, 5)].focus();
    });
  });
  campos[0].focus();
})();
