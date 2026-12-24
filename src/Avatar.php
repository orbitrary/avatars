<?php
declare(strict_types=1);

namespace Orbitrary\Comet;

/**
 * Local avatar renderer. The seed is an opaque byte string. Normalise emails in the caller if desired.
 * v1 is append-only. Preserve the order and modulus of its tables to keep existing avatars stable.
 */
final class Avatar
{
    private const PAIRS = [
        ['#FFEBCE','#EB463C'],['#BFE2FF','#185CE9'],['#C7F8F3','#067C83'],
        ['#D6C9FF','#6846C8'],['#FFCBDD','#CE3866'],['#D3F2B1','#41773E'],
        ['#FFCAB6','#B44014'],['#FFE698','#99560A'],['#B8CAF7','#323999'],
        ['#FFC8A4','#B6313D'],['#D9DBE7','#495974'],['#E6F3FA','#006594'],
        ['#B3E5ED','#3066B4'],['#FFDFEC','#9A4284'],['#FFFEFA','#F33E2E'],
        ['#EFE8D6','#725142']
    ];

    public static function svg(string $seed): string
    {
        $digest = hash('sha256', "comet/avatar/v1\0".$seed, true);
        $pick = static fn(int $i,int $limit): int => ord($digest[$i]) % $limit;
        [$bg,$color] = self::PAIRS[$pick(0,16)];
        $face = $pick(1,13);
        $tilt = [-18,-11,-6,0,6,12,17,21][$pick(2,8)];
        $flip = $pick(3,2) ? -1 : 1;
        $body = file_get_contents(__DIR__."/../assets/avatar/face-$face.svg");
        if ($body === false) throw new \RuntimeException('Comet artwork is missing.');
        $body = substr($body, strpos($body,'>')+1);
        $end = strrpos($body, '</svg>');
        if ($end === false) {
            throw new \RuntimeException('Comet artwork is malformed.');
        }
        $body = substr($body, 0, $end);
        $stars = [
            '<path d="M75 0L86 46L130 57L86 68L75 110L64 68L20 57L64 46Z"/>',
            '<path fill-rule="evenodd" d="M74 6a54 54 0 1 0 45 85A52 52 0 0 1 74 6"/>',
            '<circle cx="74" cy="58" r="44"/><ellipse cx="74" cy="58" rx="76" ry="17" stroke="currentColor" fill="none" stroke-width="9" transform="rotate(-27 74 58)"/>',
            '<path d="M30 53L121 4L85 101L73 68Z"/>',
            '<path d="M21 45L53 40L76 9L86 43L131 58L87 77L66 114L60 76L18 75Z"/>',
            '<circle cx="59" cy="73" r="33"/><circle cx="118" cy="25" r="15"/>'
        ][$pick(4,6)];
        $pattern = [
            '<circle cx="384" cy="440" r="307"/>',
            '<path d="M0 680L768 95V768H0Z"/>',
            '<path d="M0 0H280L768 690V768H620L0 120Z"/>',
            '<path d="M0 410Q360 190 768 345V768H0Z"/>',
            '<path d="M0 0H384V768H0Z"/>',
            '<circle cx="384" cy="384" r="315" stroke-width="44" stroke="currentColor" fill="none"/>'
        ][$pick(5,6)];
        $scarf = ['#F33E2E','#1366DD',$color,'#E98415'][$pick(6,4)];
        $where = $pick(7,2) ? '132 102' : '484 105';
        $dx = $pick(8,41)-20;
        $dy = $pick(9,43)+363;
        return <<<SVG
        <svg xmlns="http://www.w3.org/2000/svg" width="768" height="768" viewBox="0 0 768 768" role="img" aria-label="Comet">
        <rect width="768" height="768" fill="$bg"/>
        <g color="$color" fill="$color"><g opacity=".23">$pattern</g><g transform="translate($where)">$stars</g></g>
        <g stroke="#101D33" stroke-linejoin="round" stroke-width="15">
        <path fill="#101D33" d="M128 813Q175 519 384 517Q625 517 652 813Z"/>
        <path fill="$scarf" d="M380 622Q127 485 33 586L85 607L40 663Q139 627 324 675Z"/>
        <path fill="$scarf" d="M185 524Q336 578 590 504L609 599Q389 744 164 591Z"/>
        </g>
        <g stroke-linecap="round" stroke-linejoin="round" transform="translate(384 $dy) translate($dx 0) rotate($tilt) scale($flip 1) scale(1.38) translate(-260 -220)">$body</g>
        </svg>
        SVG;
    }
}
