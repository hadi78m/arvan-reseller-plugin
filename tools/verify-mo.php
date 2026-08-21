#!/usr/bin/env php
<?php
/**
 * Verify .mo translation file integrity.
 */
$mo_file = __DIR__ . '/../languages/arvan-reseller-plugin-fa_IR.mo';
$data = file_get_contents($mo_file);
$len = strlen($data);

if ($len < 28) { echo "ERROR: File too small\n"; exit(1); }

$magic = unpack('V', substr($data, 0, 4))[1];
$n     = unpack('V', substr($data, 8, 4))[1];
$ids_o = unpack('V', substr($data, 12, 4))[1];
$sts_o = unpack('V', substr($data, 16, 4))[1];

echo "File: {$len} bytes\n";
echo "Magic: 0x" . dechex($magic) . ($magic === 0x950412de ? ' ✓' : ' ✗ WRONG') . "\n";
echo "Entries: {$n}\n";
echo "IDs offset (where string data starts): {$ids_o}\n";
echo "Strings offset (where translation data starts): {$sts_o}\n\n";

if ($n > 5000) { echo "ERROR: Too many entries (likely corrupt)\n"; exit(1); }

// Offset table starts at byte 28 (after 7 x uint32 header).
// Each entry: [id_offset:V, id_length:V, st_offset:V, st_length:V] = 16 bytes.
// But MO format uses 8-byte entries: [offset:V, length:V] for IDs, then same for translations.
// Actually, the MO format offset table is: for each string, 2 x uint32 (offset, length).
// The IDs and translations have SEPARATE offset tables.

// Read from offset table (starts at byte 28).
$otable_start = 28;

$count = min(5, $n);
for ($i = 0; $i < $count; $i++) {
    // ID offset table entry.
    $id_pos = $otable_start + ($i * 8);
    $id_off = unpack('V', substr($data, $id_pos, 4))[1];
    $id_len = unpack('V', substr($data, $id_pos + 4, 4))[1];

    // String offset table entry.
    $st_pos = $otable_start + ($n * 8) + ($i * 8);
    $st_off = unpack('V', substr($data, $st_pos, 4))[1];
    $st_len = unpack('V', substr($data, $st_pos + 4, 4))[1];

    if ($id_off + $id_len > $len || $st_off + $st_len > $len) {
        echo "Entry {$i}: OUT OF RANGE\n";
        continue;
    }

    $id = substr($data, $id_off, $id_len);
    $st = substr($data, $st_off, $st_len);
    echo "  [{$id}] → [{$st}]\n";
}

echo "\n✅ Done\n";
