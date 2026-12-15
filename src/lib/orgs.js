// Единая палитра организаций на карте: ЖКС всегда первая (бренд-синий),
// остальные — по убыванию количества домов.
import competitors from '../data/competitors.json';
import houses from '../data/houses.json';
import points from '../data/map-points.json';
import registry from '../data/gis-city.json';
import { addressKey, otherManagedHouses } from './public-safety.js';

// The live JKS license list takes precedence over the periodic city export.
const tech = new Map(competitors.map(h => [addressKey(h), h]));
const fallback = new Map(points.map(p => [p.guid, p]));
export const hasCoordinates = h => Number.isFinite(h?.lat) && Number.isFinite(h?.lon);
function locationFor(h) {
  const card = tech.get(addressKey(h));
  if (hasCoordinates(card)) return card;
  const point = fallback.get(h.guid);
  if (!hasCoordinates(point) || addressKey(point) !== addressKey(h)) return card;
  return { ...card, lat: point.lat, lon: point.lon, coordinateSource: point.source };
}
export const competitorHouses = otherManagedHouses(houses, registry.houses).map(h => ({
  ...locationFor(h),
  ...h,
  uk: h.ogrn === '1067760313180' ? 'УК уточняется' : h.uk,
  gisUrl: 'https://dom.gosuslugi.ru/#!/house-view?guid=' + encodeURIComponent(h.guid) + '&typeCode=1',
}));
export const formatAddress = h => (h.street.startsWith('пр-т ') ? '' : 'ул. ') + h.street + ', ' + h.num;
export const cityDate = registry.date;


export const OURS_NAME = 'УК «Жилкомсервис»';
export const OURS_COUNT = houses.filter((h) => !h.archived).length;

const PALETTE = [
  '#e07b00', // оранжевый
  '#0f9d58', // зелёный
  '#8e24aa', // фиолетовый
  '#c62828', // красный
  '#00838f', // бирюзовый
  '#6d4c41', // коричневый
  '#d81b60', // розовый
  '#5e35b1', // индиго
  '#7cb342', // лайм
  '#546e7a', // серо-синий
  '#a16207', '#0077b6', '#933459', '#234d20', '#67503a', '#6272bc',
];

export function getOrgLegend() {
  const counts = Object.create(null);
  for (const c of competitorHouses) counts[c.uk] = (counts[c.uk] || 0) + 1;
  const others = Object.entries(counts)
    .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'ru'))
    .map(([name, count], i) => ({ name, count, color: PALETTE[i % PALETTE.length] }));
  return [{ name: OURS_NAME, count: OURS_COUNT, color: '#3856a3', ours: true }, ...others];
}

export function orgColor(name) {
  const found = getOrgLegend().find((o) => o.name === name);
  return found ? found.color : '#94a3b8';
}
