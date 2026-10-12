# Namyu Kit

창작 캐릭터 커뮤니티를 위한 설치형 홈페이지 빌더입니다.

## 현재 구현

- 반응형 인트로 페이지
- 설정 파일 기반 사이트 문구와 디자인 토큰
- 기본 CSP 및 브라우저 보안 헤더
- 키보드 접근성과 모션 감소 대응

## 로컬 확인

### Docker로 확인

Docker Desktop을 실행한 다음 프로젝트 루트에서 아래 명령을 실행합니다.

```bash
docker compose -f compose.preview.yml up
```

최초 실행은 PHP 이미지를 내려받느라 시간이 걸릴 수 있습니다. 브라우저에서 `http://localhost:8080`을 열고, 종료할 때는 터미널에서 `Ctrl+C`를 누릅니다.

관리자 화면은 `http://localhost:8080/admin`입니다. 로컬 미리보기 비밀번호는 `namyu-preview`이며 실제 배포에는 사용하면 안 됩니다.

### PHP로 직접 확인

PHP 8 이상이 설치된 환경에서는 프로젝트 루트에서 다음 명령을 사용할 수 있습니다.

```bash
php -S 127.0.0.1:8080 -t public
```

브라우저에서 `http://127.0.0.1:8080`을 엽니다.

## 디자인 시안

PHP나 Docker 없이도 `public/designs/index.html` 파일을 브라우저로 직접 열어 세 가지 HTML 시안을 확인할 수 있습니다. 미리보기 서버가 실행 중이면 `http://localhost:8080/designs/`에서 확인합니다.

현재 `/home`, `/guide`, `/admin`이 연결되어 있습니다. 관리자에서 사이트 이름, 소개 문구와 기본 색상을 저장하면 인트로와 홈에 반영됩니다. `/admin/pages/`에서는 블록을 겹쳐 배치하고 z-index와 레이어 순서를 조정해 저장할 수 있습니다.
