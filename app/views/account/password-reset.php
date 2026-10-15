<?php
declare(strict_types=1);
$token = (string) ($_GET["token"] ?? ($_POST["token"] ?? ""));
$message = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!namyu_verify_csrf()) {
        $message = "요청이 만료되었습니다.";
    } elseif ($token !== "") {
        if ((string) ($_POST["password"] ?? "") !== (string) ($_POST["confirmation"] ?? "")) {
            $message = "비밀번호 확인이 일치하지 않습니다.";
        } elseif (namyu_complete_password_reset($token, (string) $_POST["password"])) {
            namyu_redirect("/login?reset=1");
        } else {
            $message = "링크가 만료되었거나 비밀번호가 올바르지 않습니다. 8~72바이트로 입력해 주세요.";
        }
    } else {
        namyu_request_password_reset((string) ($_POST["email"] ?? ""));
        $message = "요청을 접수했습니다. 등록된 이메일이라면 재설정 안내가 발송됩니다.";
    }
}
?>
<!doctype html>
<html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>비밀번호 찾기</title><link rel="stylesheet" href="/assets/css/core/base.css"><link rel="stylesheet" href="/assets/css/admin/admin.css"></head>
<body class="admin-page"><main class="admin-login"><form method="post"><h1>비밀번호 찾기</h1><p role="status"><?= namyu_escape(
    $message,
) ?></p><input type="hidden" name="csrf_token" value="<?= namyu_escape(namyu_csrf_token()) ?>">
<?php if ($token !== ""): ?><input type="hidden" name="token" value="<?= namyu_escape(
    $token,
) ?>"><label>새 비밀번호<input type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password"></label><label>비밀번호 확인<input type="password" name="confirmation" minlength="8" maxlength="72" required autocomplete="new-password"></label><button>비밀번호 변경</button>
<?php else: ?><label>가입 이메일<input type="email" name="email" required autocomplete="email"></label><button>재설정 안내 받기</button><?php endif; ?><a href="/login">로그인으로</a></form></main></body></html>
