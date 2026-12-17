<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

// Reçoit le formulaire et répond en JSON :
//   200 {"ok":true}   422 {"ok":false,"errors":{"champ":"message"}}   autres {"ok":false,"message":"..."}

function reply(int $code, array $body): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function text(string $key): string
{
    $v = $_POST[$key] ?? '';
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
        return '';
    }
    return trim(preg_replace('/[\p{Cc}\s]+/u', ' ', $v));
}

function digits(string $s): string
{
    $s = strtr($s, array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9)));
    return preg_replace('/[\s.\-()]/u', '', $s);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    reply(405, ['ok' => false, 'message' => 'POST فقط']);
}

// Refuse les formulaires postés depuis un autre site.
if (isset($_SERVER['HTTP_ORIGIN'])) {
    $o = parse_url($_SERVER['HTTP_ORIGIN']);
    $from = ($o['host'] ?? '') . (isset($o['port']) ? ':' . $o['port'] : '');
    if (strcasecmp($from, $_SERVER['HTTP_HOST'] ?? '') !== 0) {
        reply(403, ['ok' => false, 'message' => 'الطلب مرفوض']);
    }
}

// PHP vide $_POST quand l'envoi dépasse post_max_size.
if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    reply(413, ['ok' => false, 'errors' => ['photo' => 'الصورة كبيرة جدا، اختاروا صورة أصغر']]);
}

// Champ invisible : seuls les robots le remplissent.
if (text('hp_check') !== '') {
    reply(400, ['ok' => false, 'message' => 'الطلب مرفوض']);
}

$in = [
    'firstName' => text('firstName'),
    'lastName' => text('lastName'),
    'address' => text('address'),
    'phone' => preg_replace('/^(\+213|00213)/', '0', digits(text('phone'))),
    'age' => digits(text('age')),
    'wilaya' => text('wilaya'),
];
$errors = [];
foreach (['firstName' => [80, 'اكتبوا الاسم'], 'lastName' => [80, 'اكتبوا اللقب'], 'address' => [255, 'اكتبوا العنوان'], 'wilaya' => [80, 'اكتبوا الولاية']] as $k => [$max, $msg]) {
    if ($in[$k] === '') {
        $errors[$k] = $msg;
    } elseif (mb_strlen($in[$k]) > $max) {
        $errors[$k] = 'النص طويل جدا';
    }
}
if (!preg_match('/^0[567]\d{8}$/D', $in['phone'])) {
    $errors['phone'] = 'اكتبوا رقم هاتف صحيح من 10 أرقام';
}
if (!preg_match('/^\d{1,3}$/D', $in['age']) || (int) $in['age'] < 1 || (int) $in['age'] > 119) {
    $errors['age'] = 'اكتبوا العمر بالأرقام';
}
if (text('agree') === '') {
    $errors['agree'] = 'يجب الموافقة على قواعد المسابقة';
}

// La photo est jugée sur son contenu, jamais sur le nom ou le type annoncés.
$types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$f = $_FILES['photo'] ?? null;
$ext = null;
if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
    $errors['photo'] = 'أضيفوا صورة المشاركة';
} elseif (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > config('max_photo_mb') * 1048576) {
    $errors['photo'] = 'الصورة كبيرة جدا، اختاروا صورة أصغر';
} elseif ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
    $errors['photo'] = 'لم يتم تحميل الصورة، أعيدوا المحاولة';
} else {
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $size = @getimagesize($f['tmp_name']);
    $ext = $size && $size['mime'] === $mime ? ($types[$mime] ?? null) : null;
    if (!$ext) {
        $errors['photo'] = 'اختاروا صورة JPG أو PNG أو WebP';
    }
}

$path = null;
$done = false;
try {
    if (too_many('form', config('max_per_hour'), 3600)) {
        reply(429, ['ok' => false, 'message' => 'محاولات كثيرة، أعيدوا المحاولة بعد قليل']);
    }
    if ($errors) {
        reply(422, ['ok' => false, 'errors' => $errors]);
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $path = data_path('photos/' . $name);
    if (!move_uploaded_file($f['tmp_name'], $path)) {
        throw new RuntimeException('Photo non enregistrée');
    }
    db()->prepare('INSERT INTO participations (created_at, first_name, last_name, address, phone, age, wilaya, photo) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([date('Y-m-d H:i:s'), $in['firstName'], $in['lastName'], $in['address'], $in['phone'], (int) $in['age'], $in['wilaya'], $name]);
    $done = true;
    hit('form');
} catch (Throwable $e) {
    error_log('[lactel] ' . $e->getMessage());
    if (!$done) {
        if ($path) {
            @unlink($path);
        }
        reply(500, ['ok' => false, 'message' => 'حدث خطأ، لم يتم تسجيل المشاركة. أعيدوا المحاولة بعد قليل']);
    }
}
reply(200, ['ok' => true]);
