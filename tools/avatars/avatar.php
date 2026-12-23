<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../../src/Avatar.php';
use Orbitrary\Comet\Avatar;

if (($argv[1] ?? '') === '--batch') {
    $out=$argv[2] ?? 'avatars';
    $n=max(1,min(10000,(int)($argv[3] ?? 250)));
    if (!is_dir($out) && !mkdir($out,0755,true)) throw new RuntimeException('Cannot create destination');
    $seen=[];
    for ($i=0,$seed=0;$i<$n;$seed++) {
        $svg=Avatar::svg('sample-'.$seed);
        $id=hash('sha256',$svg);
        if (isset($seen[$id])) continue;
        $seen[$id]=true;
        $dest=$out.'/'.sprintf('comet-%04d.svg',++$i);
        $file=fopen($dest,'xb');
        if (!$file) throw new RuntimeException('Choose an empty directory.');
        fwrite($file,$svg);
        fclose($file);
    }
    exit;
}
echo Avatar::svg($argv[1] ?? rtrim(stream_get_contents(STDIN),"\r\n"));
