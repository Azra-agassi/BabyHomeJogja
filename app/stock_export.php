<?php
declare(strict_types=1);

function stock_export_rows(array $items): Generator
{
    yield ['Kode', 'Nama Barang', 'Varian', 'Kategori', 'Stok', 'Satuan', 'Lokasi', 'Batch', 'Kedaluwarsa Terdekat', 'Status'];
    foreach ($items as $item) {
        yield [
            $item['sku'], $item['name'], $item['variant'], $item['category'], (float) $item['stock'],
            $item['unit'], $item['location'], (int) $item['batch_count'], $item['nearest_expiry'], $item['status']['label'],
        ];
    }
}

function send_stock_export(array $items, string $format): never
{
    $filename = 'stok-babyhome-' . date('Ymd-Hi');
    header('Cache-Control: private, no-store');
    if ($format === 'xlsx') {
        $workbook = stock_export_xlsx(stock_export_rows($items));
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
        echo $workbook;
        exit;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach (stock_export_rows($items) as $row) {
        fputcsv($out, $row, ',', '"', '\\');
    }
    fclose($out);
    exit;
}

function stock_export_xlsx(iterable $rows): string
{
    $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $relations = 'http://schemas.openxmlformats.org/package/2006/relationships';
    $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    $sheet = '<worksheet xmlns="' . $main . '"><sheetData>';
    foreach ($rows as $index => $row) {
        $rowNumber = $index + 1;
        $sheet .= '<row r="' . $rowNumber . '">';
        foreach ($row as $column => $value) {
            $cell = chr(65 + $column) . $rowNumber;
            if (is_int($value) || is_float($value)) {
                $sheet .= '<c r="' . $cell . '"><v>' . $value . '</v></c>';
                continue;
            }
            $value = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
            $sheet .= '<c r="' . $cell . '" t="inlineStr"><is><t xml:space="preserve">' . $value . '</t></is></c>';
        }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData></worksheet>';

    return stock_export_zip([
        '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
        '_rels/.rels' => '<Relationships xmlns="' . $relations . '">'
            . '<Relationship Id="rId1" Type="' . $office . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<workbook xmlns="' . $main . '" xmlns:r="' . $office . '">'
            . '<sheets><sheet name="Stok Barang" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="' . $relations . '">'
            . '<Relationship Id="rId1" Type="' . $office . '/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
        'xl/worksheets/sheet1.xml' => $sheet,
    ]);
}

// XLSX menggunakan arsip ZIP. Simpan entri tanpa kompresi agar berjalan tanpa ZipArchive.
function stock_export_zip(array $parts): string
{
    $entries = '';
    $directory = '';
    foreach ($parts as $name => $xml) {
        $offset = strlen($entries);
        $size = strlen($xml);
        $nameLength = strlen($name);
        $crc = crc32($xml);
        $entries .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 33, $crc, $size, $size, $nameLength, 0)
            . $name . $xml;
        $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 33, $crc, $size, $size, $nameLength, 0, 0, 0, 0, 0, $offset)
            . $name;
    }
    $count = count($parts);
    return $entries . $directory . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($directory), strlen($entries), 0);
}
