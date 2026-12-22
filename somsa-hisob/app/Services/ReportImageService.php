<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Config;

/**
 * Kunlik hisobot rasmi: 1080x1350 PNG (GD + DejaVu Sans, o‘zbek lotin harflari to‘liq).
 * Qaytaradi: vaqtinchalik fayl yo'li (chaqiruvchi o'chiradi).
 */
final class ReportImageService
{
    private const W = 1080;
    private const H = 1350;

    public static function render(array $summary, string $title, string $subtitle, string $currency): string
    {
        if (!function_exists('imagecreatetruecolor')) {
            throw new \RuntimeException('PHP GD kengaytmasi o‘rnatilmagan.');
        }

        $regular = SOMSA_ROOT . '/app/resources/fonts/DejaVuSans.ttf';
        $bold = SOMSA_ROOT . '/app/resources/fonts/DejaVuSans-Bold.ttf';
        if (!is_file($regular) || !is_file($bold)) {
            throw new \RuntimeException('Shrift fayllari topilmadi (app/resources/fonts).');
        }

        $img = imagecreatetruecolor(self::W, self::H);
        imagealphablending($img, true);
        $c = [
            'white' => self::color($img, 255, 255, 255),
            'ink' => self::color($img, 15, 23, 42),
            'muted' => self::color($img, 100, 116, 139),
            'blue' => self::color($img, 37, 99, 235),
            'blueDark' => self::color($img, 29, 78, 216),
            'soft' => self::color($img, 243, 247, 255),
            'line' => self::color($img, 226, 234, 246),
            'green' => self::color($img, 22, 163, 74),
            'red' => self::color($img, 220, 38, 38),
        ];

        imagefilledrectangle($img, 0, 0, self::W, self::H, $c['white']);

        // Sarlavha: gradient
        for ($y = 0; $y < 300; $y++) {
            $t = $y / 300;
            $col = self::color($img,
                (int) (37 + (29 - 37) * $t), (int) (99 + (78 - 99) * $t), (int) (235 + (216 - 235) * $t));
            imageline($img, 0, $y, self::W, $y, $col);
        }

        // Logotip
        imagefilledellipse($img, 150, 130, 120, 120, $c['white']);
        self::textCentered($img, 60, 150, 150, $c['blue'], $bold, 'S');
        self::text($img, 46, 230, 130, $c['white'], $bold, $title);
        self::text($img, 26, 232, 180, $c['white'], $regular, $subtitle);
        self::text($img, 24, 232, 222, $c['white'], $regular, self::periodLabel($summary['period'] ?? []));

        $t = $summary['totals'];

        // KPI kartalar
        $cards = [
            ['Ishlab chiqarildi', number_format((float) $t['produced'], 0, '.', ' ') . ' dona', $c['ink']],
            ['Sotildi', number_format((float) $t['sold'], 0, '.', ' ') . ' dona', $c['ink']],
            ['Tushum', self::money($t['revenue'], $currency), $c['ink']],
            ['Sof foyda', self::money($t['net_profit'], $currency), $t['net_profit'] >= 0 ? $c['green'] : $c['red']],
        ];
        foreach ($cards as $i => [$label, $value, $valueColor]) {
            $x = 50 + ($i % 2) * 500;
            $y = 335 + intdiv($i, 2) * 135;
            self::roundedRect($img, $x, $y, $x + 480, $y + 115, 22, $c['soft']);
            self::text($img, 26, $x + 28, $y + 45, $c['muted'], $regular, $label);
            self::text($img, 38, $x + 28, $y + 95, $valueColor, $bold, $value);
        }

        // Mahsulotlar jadvali
        self::text($img, 34, 50, 640, $c['ink'], $bold, 'Mahsulotlar');
        $headY = 680;
        self::text($img, 22, 60, $headY, $c['muted'], $bold, 'Mahsulot');
        self::textRight($img, 22, 640, $headY, $c['muted'], $bold, 'Ishlab');
        self::textRight($img, 22, 765, $headY, $c['muted'], $bold, 'Sotildi');
        self::textRight($img, 22, 880, $headY, $c['muted'], $bold, 'Brak');
        self::textRight($img, 22, 1025, $headY, $c['muted'], $bold, 'Qoldiq');
        imageline($img, 50, $headY + 14, 1030, $headY + 14, $c['line']);

        $rowY = $headY + 36;
        foreach ($summary['products'] as $idx => $p) {
            if ($idx % 2 === 0) {
                imagefilledrectangle($img, 50, $rowY - 24, 1030, $rowY + 10, $c['soft']);
            }
            self::text($img, 22, 60, $rowY, $c['ink'], $regular, self::fit($p['name'], 22, $regular, 470));
            self::textRight($img, 22, 640, $rowY, $c['ink'], $regular, (string) $p['produced']);
            self::textRight($img, 22, 765, $rowY, $c['ink'], $regular, (string) $p['sold']);
            self::textRight($img, 22, 880, $rowY, $c['muted'], $regular, (string) $p['defect']);
            self::textRight($img, 22, 1025, $rowY, $c['ink'], $regular, (string) $p['unsold_end']);
            $rowY += 36;
        }

        // Pul bloki (2 x 2)
        $moneyY = 1062;
        self::roundedRect($img, 50, $moneyY, 1030, $moneyY + 134, 22, $c['soft']);
        $moneyItems = [
            ['Tannarx', self::money($t['cogs'], $currency)],
            ['Masalliq', self::money($t['ingredient_cost'], $currency)],
            ['Xarajat', self::money($t['expenses'], $currency)],
            ['Brak qiymati', self::money($t['defect_value'], $currency)],
        ];
        foreach ($moneyItems as $i => [$label, $value]) {
            $x = 85 + ($i % 2) * 480;
            $y = $moneyY + 46 + intdiv($i, 2) * 50;
            self::text($img, 22, $x, $y, $c['muted'], $regular, $label);
            self::textRight($img, 26, $x + 400, $y, $c['ink'], $bold, $value);
        }

        // Masalliq sarfi (eng ko'p sarflanganlar)
        self::text($img, 30, 50, 1232, $c['ink'], $bold, 'Masalliq sarfi');
        $ingredients = $summary['ingredients'];
        usort($ingredients, static fn(array $a, array $b): int => $b['amount'] <=> $a['amount']);
        $ingredients = array_slice($ingredients, 0, 6);
        if ($ingredients === []) {
            self::text($img, 22, 50, 1266, $c['muted'], $regular, 'Bu davrda masalliq sarflanmagan.');
        }
        foreach ($ingredients as $i => $ing) {
            $x = 50 + ($i % 2) * 500;
            $y = 1266 + intdiv($i, 2) * 28;
            $line = self::fit($ing['name'], 22, $regular, 330) . ': ' . rtrim(rtrim(number_format((float) $ing['qty'], 3, '.', ' '), '0'), '.') . ' ' . $ing['unit'];
            self::text($img, 22, $x, $y, $c['ink'], $regular, $line);
        }

        // Pastki qism
        imageline($img, 50, 1334, 1030, 1334, $c['line']);
        self::text($img, 20, 50, 1352 - 6, $c['muted'], $regular, 'Hisobot yaratildi: ' . date('d.m.Y H:i') . ' · ' . $title);

        $dir = (string) Config::get('paths.storage') . '/tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $path = $dir . '/report-' . bin2hex(random_bytes(8)) . '.png';
        if (!imagepng($img, $path, 6)) {
            imagedestroy($img);
            throw new \RuntimeException('PNG faylni yozib bo‘lmadi.');
        }
        imagedestroy($img);
        return $path;
    }

    private static function color($img, int $r, int $g, int $b): int
    {
        return imagecolorallocate($img, $r, $g, $b);
    }

    private static function text($img, int $size, int $x, int $y, int $color, string $font, string $text): void
    {
        imagettftext($img, $size, 0, $x, $y, $color, $font, $text);
    }

    private static function textRight($img, int $size, int $xRight, int $y, int $color, string $font, string $text): void
    {
        $box = imagettfbbox($size, 0, $font, $text);
        $width = $box[2] - $box[0];
        imagettftext($img, $size, 0, $xRight - $width, $y, $color, $font, $text);
    }

    private static function textCentered($img, int $size, int $cx, int $cy, int $color, string $font, string $text): void
    {
        $box = imagettfbbox($size, 0, $font, $text);
        $width = $box[2] - $box[0];
        $height = $box[1] - $box[7];
        imagettftext($img, $size, 0, (int) ($cx - $width / 2), (int) ($cy + $height / 2), $color, $font, $text);
    }

    private static function roundedRect($img, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        imagefilledellipse($img, $x1 + $r, $y1 + $r, 2 * $r, 2 * $r, $color);
        imagefilledellipse($img, $x2 - $r, $y1 + $r, 2 * $r, 2 * $r, $color);
        imagefilledellipse($img, $x1 + $r, $y2 - $r, 2 * $r, 2 * $r, $color);
        imagefilledellipse($img, $x2 - $r, $y2 - $r, 2 * $r, 2 * $r, $color);
    }

    /** Matnni berilgan kenglikka sig'dirish (oxiri ...). */
    private static function fit(string $text, int $size, string $font, int $maxWidth): string
    {
        $box = imagettfbbox($size, 0, $font, $text);
        if ($box[2] - $box[0] <= $maxWidth) {
            return $text;
        }
        $chars = mb_str_split($text, 1, 'UTF-8');
        while ($chars !== []) {
            array_pop($chars);
            $candidate = implode('', $chars) . '…';
            $box = imagettfbbox($size, 0, $font, $candidate);
            if ($box[2] - $box[0] <= $maxWidth) {
                return $candidate;
            }
        }
        return '…';
    }

    private static function money(float|int $value, string $currency): string
    {
        return number_format((float) $value, 0, '.', ' ') . ' ' . $currency;
    }

    private static function periodLabel(array $period): string
    {
        $from = (string) ($period['from'] ?? '');
        $to = (string) ($period['to'] ?? '');
        if ($from === '') {
            return '';
        }
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $t = \DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if (!$f || !$t) {
            return $from;
        }
        return $from === $to ? $f->format('d.m.Y') : $f->format('d.m.Y') . ' — ' . $t->format('d.m.Y');
    }
}
