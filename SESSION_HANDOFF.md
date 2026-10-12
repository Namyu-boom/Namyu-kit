# NAMYU KIT 세션 인수인계

작성일: 2026-10-12 (Asia/Seoul)

## 1. 프로젝트 목표

NAMYU KIT은 개인 홈페이지와 오리지널 캐릭터 커뮤니티를 위한 소스 배포형 PHP CMS다. 일반 웹호스팅과 카페24에서도 설치하기 쉽고, 관리자가 Wix처럼 모든 페이지를 자유롭게 배치할 수 있어야 한다.

- 기술 기반: PHP 8.x, HTML, CSS, Vanilla JavaScript
- DB: MariaDB/MySQL 기본, SQLite 선택 지원 예정
- 대상 규모: 최소 1인부터 서버 사양에 따라 500명 이상
- 배포: 사용자가 파일을 업로드하고 설치 마법사로 구성하는 방식
- 작업 범위: 모든 파일과 구현은 `namyu-kit` 아래에서 해결

## 2. 필수 안전 규칙

- 이름이 `globals.properties`인 파일은 어떤 방식으로도 접근하지 않는다.
- 해당 파일을 읽기, 검색, 목록 조회, 메타데이터 확인, 수정, 복사, 이동, 삭제하지 않는다.
- 재귀 검색이나 광범위한 파일 명령에는 반드시 `globals.properties` 제외 조건을 넣는다.
- 기존 사용자 변경을 임의로 되돌리지 않는다.

## 3. 확정된 기능 범위

- 인트로와 홈
- 회원, 로그인, 마이페이지
- 캐릭터 등록, 승인, 프로필
- 관계와 페어
- 세계관 문서
- 게시판 생성 및 게시글
- 공지와 관리자 기능
- 재화, 아이템, 인벤토리, 상점
- 지역 이미지와 XY 좌표를 이용한 탐색
- 낚시터, 미끼, 획득 물품, 도감, 인벤토리 및 판매 연동
- 1:1 및 그룹 채팅
- 관리자는 모든 채팅 열람 가능, 일반 회원은 참여 채팅만 열람 가능
- 반응형 UI
- 페이지별 자유 배치 또는 코드형 UI 선택
- 보안 헤더, CSRF, 권한 검사, 안전한 업로드 등 기본 보안 정책

채팅의 초기 호스팅 호환 방식은 폴링이다. 새 메시지가 들어와도 사용자가 읽던 스크롤 위치가 강제로 맨 아래로 이동하지 않아야 한다. PHP WebSocket은 일반 웹호스팅에서 상시 프로세스 실행이 어려울 수 있으므로 별도 선택 모듈로 보는 편이 안전하다.

## 4. Wix형 페이지 편집기 요구사항

모든 공개 페이지와 기능 템플릿에서 사용할 수 있어야 한다.

- 편집할 페이지 선택
- 저장된 실제 페이지를 그대로 불러와 편집
- 텍스트, 이미지, 버튼, 카드, 게시판, 프로필, 달력, 도형, 픽토그램 배치
- 이미지 클릭 업로드
- 내부 페이지 또는 외부 URL 연결
- 요소 겹침 허용
- z-index 앞/뒤 및 맨 앞/맨 뒤 이동
- 드래그 이동과 핸들 크기 조절
- Delete/Backspace 삭제
- Ctrl/Cmd+C, V 복사 및 붙여넣기
- Ctrl/Cmd+Z, Y 실행 취소 및 다시 실행
- 글꼴, 색상, 배경, 모서리, 크기 설정
- 등장 효과, hover 효과, 지속 시간, 지연, 거리, 반복 설정
- 안전하게 검증된 CSS/JS 효과 프리셋
- 임의 코드 입력은 보안상 기본 제공하지 않음

## 5. 디자인 방향

기존의 밝고 둥근 카드형 소프트 포털 디자인은 폐기하거나 대폭 축소한다.

최종 방향은 **간결한 우주 SF 관측 인터페이스**다.

- 데스크톱 디자인 기준: 가로 1920px
- 기본 색: 검정, 백색, `#f0e9f5`
- 보조색: `#f0e9f5`에서 파생한 회보라, 청보라, 짙은 보라
- 동양 전통 문양은 사용하지 않는다.
- 레퍼런스의 노란색, 주황색, 코발트색은 그대로 사용하지 않는다.
- 얇은 궤도, 좌표선, 격자, 눈금, 별자리 연결선과 작은 데이터 캡션을 활용한다.
- 중앙에 큰 행성, 천체 또는 세계관 핵심 이미지를 둘 수 있다.
- 비대칭 레이아웃과 레이어 중첩을 허용한다.
- 넓은 여백과 조밀한 정보 영역을 대비시키되 지나치게 복잡하게 만들지 않는다.
- 의미 없는 영문 번호, 가짜 데이터, `ARCHIVE Nº 001`, `POWERED BY NAMYU KIT` 같은 예시 문구를 넣지 않는다.
- 실제 메뉴, 게시판, 캐릭터, 탐색 정보가 디자인 요소가 되어야 한다.
- 게시판, 채팅, 상점처럼 정보량이 많은 화면은 장식 밀도를 낮춰 가독성을 우선한다.

글꼴 방향:

- UI: Nexon Gothic 계열
- 제목: S-Core Dream 계열
- 본문: KoPub Dotum 계열
- 실제 폰트 파일이 없을 때는 시스템 고딕 폴백 사용

## 6. 천체 효과 요구사항

CSS와 JavaScript를 함께 사용하되 과도하지 않게 구현한다.

- 낮은 밀도의 별 입자
- 매우 느린 궤도 회전
- 포인터 이동에 따른 미세한 시차
- 라벤더 계열의 은은한 발광
- 콘텐츠를 가리지 않는 장식 레이어
- `prefers-reduced-motion` 준수
- 모바일에서는 입자 수와 애니메이션 강도를 줄임
- 키보드 및 터치 사용성을 해치지 않음

## 7. 현재 구현 상태

주요 파일:

- `plan.md`: 전체 설계
- `app/bootstrap.php`: 설정, 보안, 편집 가능 페이지, 페이지 저장 및 검증
- `app/views/editable-public.php`: 공개 페이지 공용 렌더러
- `app/views/page-editor.php`: 관리자 페이지 편집기
- `public/assets/js/page-editor.js`: 자유 배치 편집 동작
- `public/assets/css/base.css`: 공용 디자인 및 효과
- `public/assets/css/published-page.css`: 공개 편집 페이지 스타일
- `data/page-intro.json`
- `data/page-home.json`
- `data/page-guide.json`

이미 구현된 편집 기능:

- 페이지 선택 및 저장된 페이지 로드
- 자유 배치/기본 반응형 모드
- 요소 드래그, 겹침, z-index, 크기 조절
- 복사/붙여넣기, 삭제, 실행 취소/다시 실행
- 이미지 업로드
- 내부/외부 링크
- 글꼴 지정
- 등장/hover 효과
- 비/별 배경 효과 프리셋
- 프로필 및 달력 블록

보안 관련 현재 구조:

- CSP 및 nonce
- `X-Content-Type-Options`, `X-Frame-Options`, Referrer/Permissions 정책
- 안전한 링크 검증
- 업로드 MIME 및 이미지 검사
- 업로드 파일명 무작위화
- SVG 및 실행 파일 업로드 차단
- CSRF 기반 저장/업로드

SHA-256 하나만으로 전체 보안이 해결되는 것은 아니다. 비밀번호는 PHP의 `password_hash`/`password_verify`를 사용하고, 배포 단계에서 HTTPS, 세션 쿠키, 로그인 제한, 권한 검사, 출력 이스케이프, SQL 파라미터 바인딩까지 함께 검증해야 한다.

## 8. 이번 세션에서 방금 적용된 변경

`app/bootstrap.php`:

- 기본 새 페이지 캔버스를 1920×1080, 배경 `#09090c`로 변경
- 페이지 문서 검증 결과에 `canvas.width`를 보존하도록 변경
- 허용 캔버스 너비를 720~2560px로 제한

`app/views/page-editor.php`:

- 편집기 툴바에 캔버스 너비 입력 필드 추가

`public/assets/js/page-editor.js`:

- `canvas.width`를 실제 편집 캔버스 너비로 반영
- 너비 입력값을 문서에 저장하도록 연결

주의: 위 변경은 부분 적용 상태다. 아직 공개 렌더러의 1920 좌표 계산, 새 홈 JSON, 천체 효과 JS/CSS는 완성되지 않았다.

## 9. 반드시 먼저 해결할 기술 부채

일부 PHP, JSON, JavaScript 파일에 한글 모지바케와 깨진 따옴표가 보인다. 특히 다음 파일을 우선 검사해야 한다.

- `data/page-home.json`
- `app/views/editable-public.php`
- `public/assets/js/page-editor.js`
- `public/assets/css/base.css`의 KoPub 글꼴 문자열

`public/assets/js/page-editor.js`는 깨진 문자열 때문에 JavaScript 문법 오류가 있을 가능성이 높다. 새 디자인 작업 전에 UTF-8 정상 문자열로 정리하고 `node --check`로 검사한다.

## 10. 다음 세션 권장 작업 순서

1. `page-editor.js`의 깨진 문자열과 문법 오류를 정리한다.
2. `editable-public.php`를 정상 UTF-8로 정리한다.
3. 공개 렌더러가 `canvas.width`를 분모로 사용하도록 변경한다. 기존의 고정 `/11` 계산을 제거한다.
4. `data/page-home.json`을 1920px 우주 SF 홈으로 새로 작성한다.
5. 공개 홈에 장식용 궤도 및 별 레이어를 추가한다.
6. `public/assets/css/published-page.css`의 기존 소프트 포털 홈 스타일을 SF 스타일로 교체한다.
7. `public/assets/js/space-effects.js`를 추가해 입자와 시차 효과를 구현한다.
8. CSP를 유지하기 위해 외부 스크립트나 인라인 임의 JS를 사용하지 않는다.
9. PHP 문법, JSON 파싱, JavaScript 문법을 검사한다.
10. Docker가 실행 중이면 `docker compose -f compose.preview.yml up`으로 미리보기한다.

## 11. 홈 구성 제안

1920×1180 정도의 첫 홈 캔버스를 권장한다.

- 상단: 로고, 실제 메뉴, 로그인/관리자 링크
- 좌측 중앙: 사이트 이름과 간결한 소개
- 중앙 우측: 큰 궤도와 행성형 비주얼
- 하단 좌측: 공지 게시판 요약
- 하단 중앙: 탐색/낚시/상점/채팅 실제 메뉴
- 하단 우측: 로그인한 캐릭터 프로필
- 배경: 아주 옅은 격자, 별 입자, 측정선

모바일에서는 절대좌표 레이아웃을 카드 순서형 단일 열로 바꾸고 장식용 궤도 일부를 숨긴다.

## 12. 미리보기

Docker Desktop의 Linux 엔진이 실행 중일 때:

```powershell
cd C:\Users\admin\Desktop\__pycache__\namyu-kit
docker compose -f compose.preview.yml up
```

미리보기 주소:

- 홈페이지: `http://localhost:8080`
- 관리자: `http://localhost:8080/admin`
- 기존 미리보기 관리자 비밀번호: `namyu-preview`

Docker에서 `dockerDesktopLinuxEngine` 파이프 오류가 나오면 Docker Desktop 또는 Linux 컨테이너 엔진이 실행되지 않은 상태다.

## 13. Codex 화면의 Bad Request 기록

대화 중 `Edited a file, ran a command` 아래에 `{"detail":"Bad Request"}`가 표시됐다.

- NAMYU KIT 코드에서 `Bad Request` 문자열을 검색했지만 결과가 없었다.
- 홈페이지가 반환한 오류가 아니라 Codex 작업 기록 카드가 세부 결과를 가져오는 과정의 인터페이스 오류로 판단된다.
- 프로젝트 수정 자체는 적용됐다.
- 후속 세션에서는 대규모 복합 도구 호출보다 파일별 작은 수정 호출을 사용한다.

