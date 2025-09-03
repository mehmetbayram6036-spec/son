#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * CLI usage: php dene.php <sql_dosyasi>
 * Verilen SQL dosyasında VALUES kısmında şüpheli tırnak hatası olan satırları bulur.
 * Örnek hata: "Deneme'lik" (çift tırnak içinde tek tırnak barındıran değerler)
 * ya da kaçış/duble tek tırnaklarla dengelenmemiş tek tırnak sayısı.
 */

if ($argc < 2) {
    fwrite(STDERR, "Kullanım: php dene.php <dosya.sql>\n");
    exit(1);
}

$targetFile = $argv[1];

if (!is_file($targetFile) || !is_readable($targetFile)) {
    fwrite(STDERR, "Dosya okunamıyor: {$targetFile}\n");
    exit(1);
}

/**
 * Bir satırın VALUES bölümünde şüpheli tırnak kullanımı içerip içermediğini kontrol eder.
 * Kurallar:
 *  - VALUES bulunan satırda çift tırnak içinde tek tırnak: "[^\"]*'[^\"]*"
 *  - VALUES bulunan satırda kaçış/duble hariç tek tırnak sayısı tek ise (muhtemel dengesizlik)
 */
function isProblematicValuesLine(string $line): bool
{
    if (stripos($line, 'values') === false) {
        return false;
    }

    // 1) Çift tırnak içinde tek tırnak var mı?
    if (preg_match('/"[^"\n\r]*\'[^"\n\r]*"/u', $line) === 1) {
        return true;
    }

    // 2) Tek tırnak dengesizliği kontrolü (VALUES satırında)
    //    Kaçışlı (\') ve SQL standardında çiftlenmiş ('') tek tırnakları çıkartıp kalan sayıya bak.
    $tmp = $line;
    $tmp = preg_replace("/''/u", '', $tmp);      // SQL'de kaçış: ''
    $tmp = preg_replace("/\\\\'/u", '', $tmp); // MySQL tarzı kaçış: \'
    $singleCount = substr_count($tmp, "'");

    // Tek sayıda kaldıysa muhtemel dengesiz.
    if (($singleCount % 2) === 1) {
        return true;
    }

    return false;
}

$file = new SplFileObject($targetFile, 'r');
$file->setFlags(SplFileObject::DROP_NEW_LINE);

$foundAny = false;
$lineNumber = 0;
foreach ($file as $line) {
    // SplFileObject returns false at EOF; guard against it
    if ($line === false) {
        break;
    }
    $lineNumber++;

    $currentLine = (string)$line;

    if (isProblematicValuesLine($currentLine)) {
        $foundAny = true;
        // Satır numarası ve satırı aynen yazdır
        echo "Satır {$lineNumber}: {$currentLine}\n";
    }
}

if (!$foundAny) {
    echo "Şüpheli satır bulunamadı.\n";
}

