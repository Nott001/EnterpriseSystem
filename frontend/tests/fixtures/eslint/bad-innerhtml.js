// Deliberately unsafe: used by tests/eslint-bans.test.js to prove the sink ban works.
const el = document.createElement('div');
el.innerHTML = '<b>x</b>';
el.outerHTML = '<i>y</i>';
el.insertAdjacentHTML('beforeend', '<u>z</u>');
document.write('<p>w</p>');
