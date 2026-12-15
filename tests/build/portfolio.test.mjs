import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import { JSDOM } from 'jsdom';
import { addressKey, otherManagedHouses } from '../../src/lib/public-safety.js';

const read = path => fs.readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const data = name => JSON.parse(read(`src/data/${name}.json`));
const key = h => `${h.street}|${h.num}`;

test('hero, about, map legend and active map data use the same portfolio', () => {
  const houses = data('houses').filter(h => !h.archived);
  const addresses = new Set(houses.map(key));
  assert.equal(addresses.size, houses.length, 'No duplicate active houses');
  const mapped = data('houses_geo').filter(h => !h.archived && addresses.has(key(h)));
  assert.equal(mapped.length, houses.length, 'Every active house has one map record');
  assert.equal(new Set(mapped.map(key)).size, houses.length);
  for (const h of mapped) {
    assert.ok(Number.isFinite(h.lat) && h.lat >= 55.9 && h.lat <= 56.4, key(h));
    assert.ok(Number.isFinite(h.lon) && h.lon >= 93.1 && h.lon <= 93.6, key(h));
    assert.ok(Number.isFinite(h.area) && Number.isInteger(h.flats), key(h));
  }
  const others = otherManagedHouses(data('houses'), data('competitors'));
  assert.ok(others.every(h => !addresses.has(key(h))), 'No own house also shown as another company');
  const home = new JSDOM(read('dist/index.html')).window.document;
  assert.match(home.querySelector('.hero__sub').textContent, new RegExp(`Обслуживаем\\s+${houses.length}\\s`));
  assert.match(home.querySelector('.legend--ours').textContent, new RegExp(`\\(${houses.length}\\)`));
  const about = new JSDOM(read('dist/about/index.html')).window.document;
  const facts = [...about.querySelectorAll('.fact strong')].map(e => e.textContent.replace(/\s/g, ''));
  assert.deepEqual(facts.slice(0, 3), [String(houses.length), `${(Math.round(mapped.reduce((n,h) => n+h.area, 0)*100)/100).toLocaleString('ru-RU').replace(/\s/g, '')}м²`, String(mapped.reduce((n,h) => n+h.flats, 0))]);
  assert.equal(about.querySelector('time').dateTime, data('mingkh_sync').checkedAt);
  assert.equal(home.querySelector('.map-note time').dateTime, data('mingkh_sync').checkedAt);
});

test('home disclosure banner leads to the house picker without obsolete categories', () => {
  const doc = new JSDOM(read('dist/index.html')).window.document;
  const banner = doc.getElementById('disclosure');
  assert.match(banner.textContent, /Документы и отчёты — в ГИС ЖКХ/);
  assert.equal(banner.querySelectorAll('a').length, 1);
  assert.equal(banner.querySelector('a').getAttribute('href'), '/disclosure#gis-houses-title');
  assert.equal(banner.querySelectorAll('.disc-card').length, 0);
});

test('city ownership comes from GIS, markers use verified backup coordinates when needed', () => {
  const city = data('gis-city');
  const own = data('houses').filter(h => !h.archived);
  const external = otherManagedHouses(own, city.houses);
  const cards = new Map(data('competitors').map(h => [addressKey(h), h]));
  for (const point of data('map-points')) {
    const key = addressKey(point);
    assert.ok(point.lat > 56.07 && point.lat < 56.16 && point.lon > 93.27 && point.lon < 93.4);
    if (external.some(h => h.guid === point.guid && addressKey(h) === key) && !Number.isFinite(cards.get(key)?.lat)) cards.set(key, point);
  }
  const noPin = external.filter(h => !Number.isFinite(cards.get(addressKey(h))?.lat) ||
    !Number.isFinite(cards.get(addressKey(h))?.lon));
  assert.equal(new Set(city.houses.map(addressKey)).size, city.houses.length);
  assert.equal(new Set(city.houses.map(h => h.guid)).size, city.houses.length);
  const home = new JSDOM(read('dist/index.html')).window.document;
  const labels = [...home.querySelectorAll('.map-legend span')].map(e => e.textContent.trim());
  const total = labels.reduce((n, label) => n + Number(label.match(/\((\d+)\)$/)[1]), 0);
  assert.equal(total, own.length + external.length);
  for (const h of external) {
    const name = h.ogrn === '1067760313180' ? 'УК уточняется' : h.uk;
    assert.ok(labels.some(label => label.startsWith(name + ' (')), name);
  }
  const links = [...home.querySelectorAll('.unmapped a')].map(a => a.href);
  assert.equal(links.length, noPin.length);
  for (const h of noPin) assert.ok(links.includes('https://dom.gosuslugi.ru/#!/house-view?guid=' + h.guid + '&typeCode=1'));
});
