// Draws the Christmas offer's art (run from the project folder: node tools/seasonal-art.mjs public/assets/seasonal).
// wreath.svg: a fir wreath with holly, berries and twinkling lights (wreath-still.svg: no motion);
// snow.svg: slow snowfall for the card; holly.svg: a gold-edged holly sprig; glints(-still).svg: gold glints.
import { writeFileSync, mkdirSync, rmSync } from 'node:fs';
import { join } from 'node:path';

const out = process.argv[2];
mkdirSync(out, { recursive: true });
rmSync(join(out, 'fir-sprig.svg'), { force: true }); // an earlier draft
const f = (n) => Math.round(n * 10) / 10;
let seed = 11;
const rnd = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
const svg = (w, h, body, extra = '') => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" width="${w}" height="${h}"${extra}>${body}</svg>\n`;

// greens light enough to read on the evergreen card, and gold
const GREENS = ['#5E8A6B', '#4F7A5E', '#6F977A', '#46705A', '#86A88F', '#3F6A52'];
const GOLD = '#D9BE92', GOLD_LIGHT = '#F3DDA8', BERRY = '#B0302E', BERRY_DARK = '#7A1C20', LEAF = '#2F5A44';

/** A holly leaf from base to tip: sharp points along both edges, a gold edge and vein. */
function holly(base, tip, w) {
  const [bx, by] = base, ux = tip[0] - bx, uy = tip[1] - by, L = Math.hypot(ux, uy), nx = -uy / L, ny = ux / L;
  const pt = (t, off) => `${f(bx + ux * t + nx * off)} ${f(by + uy * t + ny * off)}`;
  const side = (sgn) => { const p = []; for (let k = 1; k < 8; k++) { const t = k / 8, amp = w * Math.sin(Math.PI * t) ** 0.8; p.push(pt(t, sgn * amp * (k % 2 ? 1 : 0.6))); } return p; };
  const d = `M${pt(0, 0)}L${side(1).join('L')}L${pt(1, 0)}L${side(-1).reverse().join('L')}Z`;
  return `<path d="${d}" fill="${LEAF}" stroke="${GOLD}" stroke-width=".7" stroke-linejoin="round"/><path d="M${pt(0.04, 0)}L${pt(0.9, 0)}" stroke="${GOLD}" stroke-width=".6" stroke-linecap="round"/>`;
}
const berries = (list) => list.map(([x, y, r]) => `<circle cx="${f(x)}" cy="${f(y)}" r="${r}" fill="${BERRY}" stroke="${BERRY_DARK}" stroke-width=".5"/><circle cx="${f(x - r * .35)}" cy="${f(y - r * .35)}" r="${f(r * .3)}" fill="#fff" opacity=".6"/>`).join('');

// ---------- the wreath: 200 × 200, ring of needles at radius 74 around (100, 100) ----------
function wreath(moving) {
  const C = 100, R = 74;
  let needles = '';
  let i = 0;
  for (let a = 0; a < 720; a += 2.4) { // two passes, an inner and an outer ring, for a full garland
    const th = a * Math.PI / 180, r = (a < 360 ? R - 4 : R + 4) + (rnd() - .5) * 7;
    const x = C + r * Math.cos(th), y = C + r * Math.sin(th);
    const tx = -Math.sin(th), ty = Math.cos(th); // clockwise tangent
    for (const s of [-1, 1, 0]) {
      const ang = s * (28 + rnd() * 22) * Math.PI / 180;
      const dx = tx * Math.cos(ang) - ty * Math.sin(ang), dy = tx * Math.sin(ang) + ty * Math.cos(ang);
      const l = 10 + rnd() * 7;
      const c = (i++ % 5 === 2) ? GOLD : GREENS[Math.floor(rnd() * GREENS.length)];
      needles += `<path d="M${f(x)} ${f(y)}l${f(dx * l)} ${f(dy * l)}" stroke="${c}"/>`;
    }
  }
  const at = (deg, r = R) => [C + r * Math.cos(deg * Math.PI / 180), C + r * Math.sin(deg * Math.PI / 180)];
  // holly and berries: a full cluster at the bottom, a small one upper left and upper right
  const [bx, by] = at(90);
  let deco = holly([bx, by], [bx - 26, by + 9], 7) + holly([bx, by], [bx + 26, by + 9], 7) + holly([bx, by], [bx - 6, by - 22], 5.5)
    + berries([[bx - 4.5, by - 1, 3.8], [bx + 4.5, by - 1, 3.8], [bx, by - 7, 3.6]]);
  for (const deg of [212, 328]) {
    const [x, y] = at(deg), [tx2, ty2] = at(deg + 14);
    deco += holly([x, y], [tx2 + (tx2 - x) * .2, ty2 + (ty2 - y) * .2], 5) + berries([[x - 2, y + 1.5, 2.9], [x + 3, y - 1, 2.9]]);
  }
  // fairy lights around the ring
  let lights = '';
  for (let k = 0; k < 16; k++) {
    const deg = k * 22.5 + 11, [x, y] = at(deg, R + (k % 2 ? 5 : -5));
    if (deg > 60 && deg < 120) continue; // behind the bottom cluster
    const dur = f(2.2 + rnd() * 1.6), begin = f(rnd() * 2);
    const anim = moving ? `<animate attributeName="opacity" values=".3;1;.3" dur="${dur}s" begin="${begin}s" repeatCount="indefinite"/>` : '';
    lights += `<g${moving ? '' : ` opacity="${k % 3 ? .85 : .5}"`}><circle cx="${f(x)}" cy="${f(y)}" r="5" fill="${GOLD_LIGHT}" opacity=".25"/><circle cx="${f(x)}" cy="${f(y)}" r="2" fill="#FFF6DD"/>${anim}</g>`;
  }
  const ring = `<circle cx="${C}" cy="${C}" r="56" fill="none" stroke="${GOLD}" stroke-width=".6" opacity=".55"/>`;
  return svg(200, 200, ring + `<g stroke-width="1.3" stroke-linecap="round">${needles}</g>` + deco + lights);
}
writeFileSync(join(out, 'wreath.svg'), wreath(true));
seed = 11;
writeFileSync(join(out, 'wreath-still.svg'), wreath(false));

// ---------- snow: 300 × 360, small flakes drifting down, each on its own slow loop ----------
let flakes = '';
for (let k = 0; k < 34; k++) {
  const x = f(rnd() * 300), r = f(.6 + rnd() * 1.1), o = f(.22 + rnd() * .4), dur = f(10 + rnd() * 9), drift = f((rnd() - .5) * 24);
  flakes += `<circle cx="${x}" cy="-6" r="${r}" fill="#fff" opacity="${o}"><animateTransform attributeName="transform" type="translate" values="0 0;${drift} 372" dur="${dur}s" begin="-${f(rnd() * dur)}s" repeatCount="indefinite"/></circle>`;
}
writeFileSync(join(out, 'snow.svg'), svg(300, 360, flakes, ' preserveAspectRatio="xMidYMid slice"'));

// ---------- the phone tag's corner: a gold-edged holly sprig, 48 × 20 ----------
writeFileSync(join(out, 'holly.svg'), svg(48, 20, holly([22, 11], [3, 6.5], 4.6) + holly([26, 11], [45, 6.5], 4.6)
  + berries([[21.6, 12.6, 2.3], [26.4, 12.6, 2.3], [24, 9, 2.3]])));

// ---------- gold glints around the card's corner (glints-still.svg: no motion) ----------
const star = (x, y, s) => `M${x} ${y - s}Q${x} ${y} ${x + s} ${y}Q${x} ${y} ${x} ${y + s}Q${x} ${y} ${x - s} ${y}Q${x} ${y} ${x} ${y - s}Z`;
const stars = [[24, 30, 5.5, 0, 3.4], [70, 8, 3.6, 1.1, 2.8], [150, 18, 6.5, 2.2, 3.8], [168, 70, 3.8, .6, 3.1], [158, 120, 4.6, 1.7, 3.6], [8, 64, 3.2, 2.6, 3]];
const grad = '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#F6E7C8"/><stop offset=".55" stop-color="#D9BE92"/><stop offset="1" stop-color="#B38B5D"/></linearGradient></defs>';
const glints = (moving) => svg(180, 130, grad + stars.map(([x, y, s, b, d]) => `<path d="${star(x, y, s)}" fill="url(#g)"${moving
  ? `><animate attributeName="opacity" values=".15;1;.15" keyTimes="0;.5;1" dur="${d}s" begin="${b}s" repeatCount="indefinite"/></path>`
  : ` opacity="${s > 5 ? .95 : .55}"/>`}`).join(''));
writeFileSync(join(out, 'glints.svg'), glints(true));
writeFileSync(join(out, 'glints-still.svg'), glints(false));
console.log('ok');
