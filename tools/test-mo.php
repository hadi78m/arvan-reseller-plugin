#!/usr/bin/env php
<?php
$mo = 'arvan-reseller-plugin/languages/arvan-reseller-plugin-fa_IR.mo';
$f = fopen($mo, 'rb');
$data = fread($f, filesize($mo));
fclose($f);

$n = unpack('V', substr($data, 8, 4))[1];
$io = unpack('V', substr($data, 12, 4))[1];
$so = unpack('V', substr($data, 16, 4))[1];
echo "Entries: {$n}\n";

for ($i = 0; $i < min(10, $n); $i++) {
    $id_o = unpack('V', substr($data, $io + $i*8, 4))[1];
    $id_l = unpack('V', substr($data, $io + $i*8 + 4, 4))[1];
    $st_o = unpack('V', substr($data, $so + $i*8, 4))[1];
    $st_l = unpack('V', substr($data, $so + $i*8 + 4, 4))[1];
    $id = substr($data, $id_o, $id_l);
    $st = substr($data, $st_o, $st_l);
    echo "  [{$id}] → [{$st}]\n";
}
