// Accept the address format displayed in search results and copied from house cards.
export function normalizeAddress(value) {
  return String(value ?? '').toLowerCase().replace(/ё/g, 'е').trim()
    .replace(/^(?:ул(?:ица)?\.?\s+|ул\.)/, '')
    .replace(/[,№\s]+/g, ' ')
    .replace(/(?:^| )д(?:ом)?\.?\s*(?=\d)/g, ' ').trim();
}
