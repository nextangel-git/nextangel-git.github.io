import io
import json
import os
import subprocess
import shutil
import tarfile
import unittest
from scripts import gis_city as city


def csv_part(n, ogrn='1142452001350'):
    header = [''] * 23
    header[0], header[4], header[5], header[7], header[8], header[16], header[20] = (
        'Адрес ОЖФ', 'Способ управления', 'ОГРН организации', 'Наименование организации',
        'Тип дома', 'Дата сноса объекта', 'Глобальный уникальный идентификатор дома')
    row = [''] * 23
    row[0] = f'662501, Красноярский край, г. Сосновоборск, пр-кт. Мира, д. {n}'
    row[5], row[8], row[20] = ogrn, 'Многоквартирный', f'12345678-0000-0000-0000-{n:012}'
    lines = [header, row]
    for i, value in [(21, 'premise'), (22, 'room'), (16, '01.01.2000'), (8, 'Жилой'), (0, 'Другой город')]:
        copy = row.copy()
        copy[i] = value
        lines.append(copy)
    return ''.join('|'.join(line) + '\n' for line in lines).encode()


class CityTest(unittest.TestCase):
    def test_multiple_parts_no_premises(self):
        sample = io.BytesIO()
        with tarfile.open(fileobj=sample, mode='w:gz') as archive:
            for n in (6, 8):
                item = tarfile.TarInfo(f'Сведения по ОЖФ Красноярский край на 13-12-2026_{n}.csv')
                data = csv_part(n)
                item.size = len(data)
                archive.addfile(item, io.BytesIO(data))
        sample.seek(0)
        houses = city.parse(city.region_rows(sample))
        self.assertEqual([x['num'] for x in houses], ['6', '8'])
        self.assertEqual(houses[0]['street'], 'пр-т Мира')
        self.assertEqual(houses[0]['uk'], 'УК «Жилкомцентр»')

    def test_missing_uk_not_replaced_by_mingkh(self):
        house, = city.parse(city.rows(io.BytesIO(csv_part(1, ''))))
        self.assertEqual(house['uk'], 'УК не указана')

    def test_duplicates_and_short_exports_rejected(self):
        records = list(city.rows(io.BytesIO(csv_part(6))))
        with self.assertRaises(ValueError):
            city.parse(records * 2)
        with self.assertRaises(ValueError):
            city.validate(city.parse(records), [], [])

    def test_schema_change_rejected(self):
        with self.assertRaises(ValueError):
            list(city.rows(io.BytesIO(b'unexpected\n')))

    @unittest.skipUnless(shutil.which(os.environ.get('PHP_BIN', 'php')), 'PHP not found')
    def test_nic_reader_crosses_tar_and_csv_boundaries(self):
        source = json.loads((city.DATA / 'gis-city.json').read_bytes())
        sample = io.BytesIO()
        with tarfile.open(fileobj=sample, mode='w:gz', format=tarfile.GNU_FORMAT) as archive:
            for name, houses in [('Адыгея', []), ('Красноярский край_1', source['houses'][:80]),
                                 ('Красноярский край_2', source['houses'][80:]), ('Крым', [])]:
                item = tarfile.TarInfo('Сведения по ОЖФ ' + name + '.csv')
                data = [csv_part(1).splitlines()[0]]
                for h in houses:
                    row = csv_part(1, h['ogrn']).splitlines()[1].decode().split('|')
                    street = h['street'].replace('пр-т ', 'пр-кт. ') if h['street'].startswith('пр-т ') else 'ул. ' + h['street']
                    row[0] = '662501, Красноярский край, г. Сосновоборск, ' + street + ', д. ' + h['num'].replace(' корпус ', ', корп. ')
                    row[20] = h['guid']
                    row[7] = h['uk']
                    data.append('|'.join(row).encode())
                block = b'\r\n'.join(data)
                item.size = len(block)
                archive.addfile(item, io.BytesIO(block))
        php = '''
            require 'server/sync/cron.php';
            $old=json_decode(file_get_contents('src/data/gis-city.json'),true);
            $links=json_decode(file_get_contents('src/data/gis-links.json'),true);
            $reader=new JksCity($old);
            $z=inflate_init(ZLIB_ENCODING_GZIP);
            while (!feof(STDIN)) {
                if ($reader->feed(inflate_add($z,fread(STDIN,37),ZLIB_SYNC_FLUSH))) break;
            }
            echo json_encode($reader->result($old['date'],$old,$links)['houses']);
        '''
        result = subprocess.run([os.environ.get('PHP_BIN','php'), '-r', php], input=sample.getvalue(),
                                capture_output=True, cwd=city.ROOT, check=True)
        self.assertCountEqual(json.loads(result.stdout), source['houses'])
