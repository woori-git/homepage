<?php
// 홈페이지 온라인 문의 → 메일 전송 (우리컨설팅 리뉴얼 사이트)
// 받는 주소를 바꾸려면 아래 TO 한 줄만 고치면 됩니다.
const TO   = 'master@woori-consulting.com';
const FROM = 'noreply@woori-consulting.com';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function out($ok, $code = 200) { http_response_code($code); echo json_encode(['ok' => $ok]); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(false, 405);

$in = json_decode(file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($in)) out(false, 400);

// 스팸 로봇이 채우는 숨은 칸: 채워져 있으면 접수한 척하고 버림
if (!empty($in['web'])) out(true);

$one = function ($k, $max) use ($in) {          // 한 줄 값: 줄바꿈 제거
  return mb_substr(trim(preg_replace('/[\r\n\t]+/', ' ', (string)($in[$k] ?? ''))), 0, $max);
};
$name  = $one('name', 100);
$tel   = $one('tel', 50);
$email = $one('email', 200);
$topic = $one('topic', 50);
$lang  = $one('lang', 5) === 'en' ? 'EN' : 'KO';
$msg   = mb_substr(trim((string)($in['msg'] ?? '')), 0, 5000);

if ($name === '' || $tel === '' || $msg === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(false, 422);

// 같은 IP에서 1분에 3건 넘게 오면 막음
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$f  = sys_get_temp_dir() . '/woori_contact_' . md5($ip);
$t  = array_filter(explode(',', @file_get_contents($f) ?: ''), function ($x) { return $x !== '' && (int)$x > time() - 60; });
if (count($t) >= 3) out(false, 429);
$t[] = time(); @file_put_contents($f, implode(',', $t));

mb_internal_encoding('UTF-8');
$subject = mb_encode_mimeheader("[홈페이지 문의/$lang] $topic - $name", 'UTF-8', 'B');
$body = "홈페이지 온라인 문의가 접수되었습니다.\n\n"
      . "이름: $name\n연락처: $tel\nEmail: $email\n문의분야: $topic\n언어: $lang\n\n"
      . "문의내용:\n$msg\n\n---\n접수 시각: " . date('Y-m-d H:i:s') . " / IP: $ip\n";
$headers = "From: =?UTF-8?B?" . base64_encode('우리컨설팅 홈페이지') . "?= <" . FROM . ">\r\n"
         . "Reply-To: $email\r\n"
         . "MIME-Version: 1.0\r\n"
         . "Content-Type: text/plain; charset=UTF-8\r\n"
         . "Content-Transfer-Encoding: base64\r\n";

$sent = mail(TO, $subject, chunk_split(base64_encode($body)), $headers, '-f' . FROM);
out($sent, $sent ? 200 : 500);
