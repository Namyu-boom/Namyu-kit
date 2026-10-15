# 카페24 배포 점검표

## 배포 전

- 2026-10-15 변경: 페이지 저장은 초안이며 **공개하기**로 발행한다. 초안 미리보기는 관리자 전용이다.
- PHP 8.3을 권장한다. 기본 Apache 배포의 HTTPS 강제 규칙과 Headers/Deflate 모듈 지원을 확인한다. 프록시가 TLS를 종료하면 서버의 신뢰 가능한 HTTPS 상태 전달을 설정한다.
- 폰트는 `public/assets/fonts`와 라이선스 파일을 포함해 배포한다. 외부 Google Fonts 연결은 필요하지 않다.
- 비밀번호 찾기를 사용하려면 관리자 기본 설정의 HTTPS 공개 주소 또는 `NAMYU_PUBLIC_URL`과 PHP 메일 발송 기능을 설정하고 실제 전달을 확인한다.
- `data/attachments`도 업로드 이미지와 함께 별도로 백업한다. `data/backups`의 복원 전 DB 사본과 `data/restore.lock`은 운영 파일이며 웹에 노출하거나 배포본에 넣지 않는다.
- 복원은 현재 형식의 모든 테이블이 포함된 DB 백업을 사용한다. 신규 페이지 접근을 잠시 막으며 성공/실패 종료 시 복원 잠금을 제거한다. 강제 종료 후에는 복원이 종료되었는지 확인한 다음 잠금을 관리한다.

- PHP 8.3, MariaDB/MySQL, `pdo_mysql`, `mbstring`, `fileinfo` 확장을 확인한다. 자동 썸네일에는 GD가 필요하다.
- `.user.ini`는 PHP-FPM/CGI에서 적용되며 Apache mod_php에서는 동일 내용을 서버 PHP 설정에 반영해야 한다. 미리보기 Dockerfile은 이 설정을 PHP conf.d로 복사한다. 실제 upload_max_filesize/post_max_size/memory_limit을 확인한다.
- 웹 루트가 `public` 디렉터리를 가리키도록 설정한다. 상위 프로젝트 폴더를 웹에 직접 노출하지 않는다.
- `data` 디렉터리는 PHP 프로세스가 읽고 쓸 수 있게 하되, 웹에서 직접 접근할 수 없게 설정한다.
- HTTPS 인증서를 적용하고 HTTP 요청을 HTTPS로 리디렉션한다.
- `data/database.php`는 설치 화면에서 생성되므로 Git 또는 배포 ZIP에 실제 운영 비밀번호를 넣지 않는다.
- `data/uploads`와 `data/installed.lock`은 운영 데이터이므로 새 배포 파일로 덮어쓰지 않는다.

## 최초 설치

1. 프로젝트 파일을 계정의 비공개 상위 폴더에 업로드한다.
2. 도메인 웹 루트를 `public`으로 연결한다.
3. 브라우저에서 `/install/`을 열고 DB 호스트, 포트, DB명, 사용자, 비밀번호 및 첫 owner 계정을 입력한다.
4. 설치 완료 뒤 `/admin/`으로 로그인해 상태·로그 화면에서 DB, 설치 잠금, data 쓰기 권한을 확인한다.
5. 테스트 회원·게시글·이미지 업로드·백업 다운로드를 각각 한 번씩 확인한다.

## 업데이트 배포

1. 관리자 `백업·복원`에서 DB JSON 백업을 내려받고 서버의 `data/uploads`를 별도로 보관한다.
2. 유지 보수 공지를 게시한다.
3. 새 코드의 `app`, `public` 및 배포 문서를 업로드한다. `data/database.php`, `data/uploads`, `data/installed.lock`은 유지한다.
4. `/admin/`을 한 번 열어 스키마 마이그레이션을 실행한다.
5. 상태·로그, 로그인, 게시판 작성, 이미지 표시, 페이지 편집 저장을 확인한다.
6. 오류가 있으면 직전 코드와 DB JSON·업로드 백업을 이용해 복원한다.

## 배포 후 확인 URL

- `/` 인트로
- `/home` 공개 홈
- `/login` 로그인
- `/admin` 관리자 로그인
- `/admin/status` 상태 점검
- `/admin/backup` 백업·복원
- `/board/notice` 공지 게시판

## 보안 확인

- 운영 DB 비밀번호와 owner 비밀번호를 문서·소스·브라우저 HTML에 넣지 않는다.
- 업로드 디렉터리에서 PHP 등 실행 가능한 파일을 실행하지 못하도록 웹 서버 설정을 둔다.
- 정기적으로 백업 JSON과 `data/uploads`를 서로 다른 저장소에 보관한다.
