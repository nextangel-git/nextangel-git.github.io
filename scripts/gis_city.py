"""Build a public city snapshot from the official OZhF export, without retaining premises."""
import csv
import gzip
import json
import re
import tarfile
import urllib.request
from datetime import date, datetime
from pathlib import Path
from uuid import UUID

ROOT = Path(__file__).resolve().parents[1]
DATA = ROOT / 'src/data'
EXPORT = 'https://dom.gosuslugi.ru/egisso/rao'
CITY = 'г. Сосновоборск,'
REGION = 'Красноярский край'
JKS = '1067760313180'
NAMES = {
    JKS: 'УК «Жилкомсервис»',
    '1222400010810': 'УК «Мироградъ»',
    '1242400000248': 'УК «Сосновоборская»',
    '1202400003585': 'ТСН «Соседи»',
    '1192468016564': 'ТСН «Мироградъ»',
    '1232400002845': 'ТСН «Наша крепость»',
    '1022400559081': 'ТСЖ «Вербена»',
    '1092404001470': 'ТСЖ «Новосел»',
    '1192468034725': 'ТСН «Весенняя-4»',
    '1022400560412': 'ТСЖ «Изумруд»',
    '1212400004981': 'УК «Восходящая»',
    '1142452001350': 'УК «Жилкомцентр»',
}


def rows(stream):
    header = stream.readline().decode('utf-8-sig').strip().split('|')
    if len(header) != 23 or [header[i] for i in (0, 4, 8, 16, 20)] != [
        'Адрес ОЖФ', 'Способ управления', 'Тип дома', 'Дата сноса объекта',
        'Глобальный уникальный идентификатор дома'
    ] or not header[5].startswith('ОГРН ') or not header[7].startswith('Наименование организации'):
        raise ValueError('Unexpected GIS export format')
    marker = CITY.encode()
    for line in stream:
        if marker not in line:
            continue
        row = next(csv.reader([line.decode('utf8')], delimiter='|', strict=True))
        if len(row) != len(header):
            raise ValueError('Invalid GIS row')
        if CITY not in row[0] or REGION not in row[0] or row[8] != 'Многоквартирный' or row[16]:
            continue
        if row[21] or row[22]:
            continue
        yield row


def region_rows(response):
    found = False
    with gzip.GzipFile(fileobj=response) as gz, tarfile.open(fileobj=gz, mode='r|', bufsize=262144) as archive:
        for member in archive:
            if not member.isfile():
                continue
            if REGION not in member.name:
                if found:
                    break  # files are grouped by region in this export
                continue
            print(member.name, flush=True)
            found = True
            with archive.extractfile(member) as stream:
                yield from rows(stream)
    if not found:
        raise ValueError('Missing regional export')


def parse(records):
    result = {}
    seen = set()
    for row in records:
        match = re.fullmatch(r'.*г\. Сосновоборск, (ул\.|пр-кт\.?) (.+?), д\. ([^,]+)', row[0].replace(', корп. ', ' корпус '))
        if not match:
            raise ValueError('Unrecognized GIS house address: ' + row[0])
        kind, street, num = match.groups()
        if kind.startswith('пр-кт'):
            street = 'пр-т ' + street
        guid = str(UUID(row[20]))
        key = (street.casefold().replace('ё', 'е'), num.casefold())
        ogrn = row[5].strip()
        if ogrn and not re.fullmatch(r'\d{13}|\d{15}', ogrn):
            raise ValueError('Invalid organization ID')
        name = NAMES.get(ogrn) or ' '.join(row[7].split())
        if not name:
            name = {'Непосредственное управление': 'Непосредственное управление',
                    'Не выбран': 'Способ управления не выбран'}.get(row[4], 'УК не указана')
        if key in result or guid in seen:
            raise ValueError('Duplicate GIS address or GUID: ' + row[0])
        seen.add(guid)
        result[key] = dict(street=street, num=num, guid=guid, ogrn=ogrn, uk=name)
    return [result[k] for k in sorted(result)]


def validate(houses, previous, links):
    ids = {x['guid'] for x in houses}
    old = {x['guid'] for x in previous}
    own = {x['houseUrl'].split('guid=')[1].split('&')[0] for x in links}
    if len(ids) < 140 or len(old - ids) > len(old) * .1 or len(own & ids) < len(own) * .95:
        raise ValueError('Incomplete city export or inconsistent GIS identifiers')
    if len([h for h in houses if h['ogrn'] == JKS]) < .9 * len(own):
        raise ValueError('Unexpected JKS coverage')


def main():
    path = DATA / 'gis-city.json'
    previous = json.loads(path.read_bytes())
    with urllib.request.urlopen(urllib.request.Request(EXPORT, method='HEAD'), timeout=45) as head:
        url = head.url
    if not url.startswith('https://dom.gosuslugi.ru/ozhf/'):
        raise ValueError('Unknown export location')
    stamp = datetime.strptime(url.rsplit('_', 1)[1], '%d-%m-%Y.tar.gz').date()
    if stamp > date.today() or stamp.isoformat() < previous['date']:
        raise ValueError('Invalid GIS release date')
    if stamp.isoformat() == previous['date']:
        print('Current export already processed', stamp)
        return
    with urllib.request.urlopen(url, timeout=120) as response:
        houses = parse(region_rows(response))
    validate(houses, previous['houses'], json.loads((DATA / 'gis-links.json').read_bytes())['houses'])
    path.write_text(json.dumps(dict(date=stamp.isoformat(), houses=houses), ensure_ascii=False, indent=2) + '\n', encoding='utf8')
    with (ROOT / 'SUMMARY.md').open('a', encoding='utf8') as log:
        log.write(f'\n- ГИС ЖКХ за {stamp} — загружено {len(houses)} МКД Сосновоборска и сведения об управлении.\n')


if __name__ == '__main__':
    main()
