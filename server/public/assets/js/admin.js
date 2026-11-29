// Admin: potvrzení mazání a přepínání polí formuláře události (CSP nepovoluje inline skripty).
document.addEventListener('submit', (ev) => {
  const msg = ev.target.dataset.confirm;
  if (msg && !window.confirm(msg)) ev.preventDefault();
});

const allDay = document.getElementById('all_day');
if (allDay) {
  const toggle = () => {
    document.querySelectorAll('[data-timed]').forEach((el) => { el.hidden = allDay.checked; });
  };
  allDay.addEventListener('change', toggle);
  toggle();
}
