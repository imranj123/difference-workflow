<?php
declare(strict_types=1);
// Brand logos: one square image per brand, shown next to the brand name everywhere.
function logo_dir(): string {
    $d = APP_ROOT . '/storage/logos';
    if (!is_dir($d)) mkdir($d, 0775, true);
    return $d;
}
function brand_logos(): array {
    static $m = null;
    if ($m === null) { try { $m = array_column(rows('SELECT id, logo FROM brands WHERE logo IS NOT NULL'), 'logo', 'id'); } catch (Throwable $e) { $m = []; } }
    return $m;
}
function brand_logo_url(int $brandId): ?string {
    $f = brand_logos()[$brandId] ?? null;
    return $f ? rtrim((string)cfg('app_url'), '/') . '/logo.php?b=' . $brandId . '&v=' . substr(md5($f), 0, 6) : null;
}
// The logo if there is one, otherwise the brand's colour square.
function brand_mark(int $brandId, ?string $color, int $size = 16, string $alt = ''): string {
    $u = brand_logo_url($brandId);
    if ($u) return '<img class="blogo" src="' . h($u) . '" width="' . $size . '" height="' . $size . '" alt="' . h($alt) . '" loading="lazy">';
    return '<span class="sq" style="background:' . h(safe_color((string)$color)) . '"></span>';
}
// Save an uploaded logo as a 256 x 256 PNG (keeps transparency, fits the whole logo in).
function save_brand_logo(int $brandId, array $file): void {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('The logo did not arrive.');
    if ($file['size'] > 5 * 1048576) throw new RuntimeException('Logos can be up to 5 MB.');
    $info = @getimagesize($file['tmp_name']);
    $load = [IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_GIF => 'imagecreatefromgif', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
    if (!$info || !isset($load[$info[2]])) throw new RuntimeException('Use a PNG, JPG, WebP or GIF image for the logo.');
    $src = @$load[$info[2]]($file['tmp_name']);
    if (!$src) throw new RuntimeException('Could not read that image.');
    $S = 256; $dst = imagecreatetruecolor($S, $S);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagealphablending($dst, true);
    [$w, $hgt] = [$info[0], $info[1]]; $k = min($S / $w, $S / $hgt); $nw = (int)round($w * $k); $nh = (int)round($hgt * $k);
    imagecopyresampled($dst, $src, (int)(($S - $nw) / 2), (int)(($S - $nh) / 2), 0, 0, $nw, $nh, $w, $hgt);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    $fn = 'b' . $brandId . '-' . bin2hex(random_bytes(4)) . '.png';
    imagepng($dst, logo_dir() . '/' . $fn, 6);
    $old = val('SELECT logo FROM brands WHERE id = ?', [$brandId]);
    if ($old) @unlink(logo_dir() . '/' . basename((string)$old));
    q('UPDATE brands SET logo = ? WHERE id = ?', [$fn, $brandId]);
}
function remove_brand_logo(int $brandId): void {
    $old = val('SELECT logo FROM brands WHERE id = ?', [$brandId]);
    if ($old) @unlink(logo_dir() . '/' . basename((string)$old));
    q('UPDATE brands SET logo = NULL WHERE id = ?', [$brandId]);
}
