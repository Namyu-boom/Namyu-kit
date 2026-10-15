## 2026-10-15 최신 인수인계

이하 10월 14일 내용은 이전 기록입니다. 현재 구현과 검증 상태는 WORK_LOG_2026-10-15.md와 REMAINING_WORK_2026-10-15.md를 우선합니다. 편집기 저장은 초안이며 공개하기가 별도입니다. 초안에 revision 충돌 검사가 있으므로 클라이언트는 응답 revision을 갱신해야 합니다. model/tools 스크립트를 page-editor.js보다 먼저 로드합니다.

새 앱 모듈: page-design.php, markdown.php, extensions.php, attachments.php, password-reset.php. 새 테스트: session-review.php, session-browser.test.cjs, fishing-chat.test.cjs. 기존 회귀 테스트의 경로와 API/DOM 계약은 최신 폴더 구조로 갱신했습니다.

# NAMYU KIT 세션 인수인계

갱신일: 2026-10-15 (Asia/Seoul).

## 목표와 현재 기반

개인 홈페이지와 창작 캐릭터 커뮤니티를 위한 소스 배포형 PHP CMS다. 관리자가 공개 페이지·기능 템플릿을 자유롭게 편집하며 일반 웹호스팅 설치를 목표로 한다.

- 구현: PHP 8.3, PDO, MariaDB/MySQL, HTML/CSS, Vanilla JavaScript
- 프로젝트: `C:/Users/admin/Desktop/__pycache__/namyu-kit`
- 실행: `docker compose -f compose.preview.yml up`
- 홈페이지/관리자: `http://localhost:8080/`, `/admin`
- 기존 Docker DB와 사용자 문서가 있으므로 초기화하지 않는다. 예전 관리자 비밀번호의 유효성을 가정하지 않는다.

## 반드시 지킬 사용자 지침

- 이름이 `globals.properties`인 파일은 읽기·검색·목록 조회·메타데이터 확인·수정·복사·이동·삭제 등 어떤 방식으로도 접근하지 않는다. 넓은 검색에는 파일명 제외 조건을 명시한다.
- 기존 사용자 문서, 메뉴, 이미지, 데이터와 작업 변경을 임의로 되돌리지 않는다.
- 사용자 요청 없이 하위 에이전트를 생성하지 않는다.
- CSS 규칙은 한 줄로 쓰고 HTML/PHP/JS는 줄바꿈과 들여쓰기를 유지한다.
- 한국어 사용자를 기준으로 버튼·입력 예시·안내를 작성한다.
- CMS에 임의의 장식이나 특정 디자인을 강제로 넣지 않는다. 저장한 배치·줄 간격·색상·효과를 공개 화면에서 보존한다.
- 메뉴는 0개를 허용하고 필수 메뉴를 강제하지 않는다. 메뉴는 템플릿을 연결하며 저장 문구는 ‘저장’이다.
- 관리자 목록/상세/폼을 한 화면에 전부 넣지 않는다.
- 이미지 경로 직접 입력 대신 첨부와 미리보기, 원본 비율 유지 편집을 제공한다.
- 공통 요소 사용 여부는 전체 설정, 페이지 설정은 숨김 예외로 관리한다.
- 캐릭터 추가 항목은 관리자에서 관리하고 성장 단계는 켠 경우에만 사용한다.

## 최근 반영 내용

- 게시글 작성 후 목록 누락, 메뉴 저장 충돌·롤백, 구매 재화 차감, 게임 보상·쿨다운, 채팅 최신 메시지 처리와 폼 유지 등을 보강했다.
- 게시판/캐릭터 목록은 템플릿에서 실제 데이터를 반복 출력한다. 기능 템플릿에 기존 기능 화면을 연결한다.
- 아이템 카테고리와 캐릭터 마이룸을 추가했다. 마이룸 오른쪽에는 가구 인벤토리를 표시하며 수량·소유권·배치 반환을 서버에서 검증한다.
- `/admin/character-fields`에서 글·숫자·이미지 추가 항목과 필수 여부를 관리한다. 캐릭터 본문과 추가 값은 함께 저장한다.
- 편집기는 자유 배치, 기본 높이 1080px, 높이 상한 없음, 확대 시 가로 스크롤·Shift+휠·Space+드래그·가운데 버튼 이동을 지원한다.
- 수치는 슬라이더+숫자+단위로 표시한다. 줄 간격과 0.1px 자간, Google Fonts를 연결했다.
- HTML 들여쓰기 공백을 본문에서 분리하고 홈 전용 스타일의 배치·줄 간격 덮어쓰기를 제거했다. 공개 화면 보기 전에 저장한다.
- 공통 영역은 페이지 캔버스와 같은 원점·너비 기준으로 배치한다. 창 높이에 따라 축소하지 않는다.
- 레이어는 썸네일, z-index, 위·아래 이동, 드래그 정렬을 제공한다.
- hover/등장 효과와 비·눈 배경 효과 설정을 표시한다. 비는 앞·뒤 빗줄기와 물 튀김으로 변경했다.
- CMS 공통 CSS를 마지막에 적용해 색상칩+코드, 체크박스, 버튼 상태와 관리자 레이아웃을 정리했다. 캐릭터 항목 설정의 중첩 관리자 문서를 제거했다.

## 핵심 파일

- `app/bootstrap.php`: 인증·설정·페이지 문서·템플릿·메뉴 저장/검증
- `app/community.php`: 카테고리·마이룸·추가 캐릭터 항목·공통 표시 보조 함수
- `public/index.php`: 라우팅, 공통 영역/관리자 자산 연결
- `app/views/page-editor.php`, `public/assets/js/page-editor.js`: 편집기
- `app/views/editable-public.php`, `common-layer.php`: 공개 렌더링
- `template-collection.php`, `template-feature.php`: 실제 목록·기능 연결
- `public/assets/css/cms-admin.css`: 관리자·편집기 공통 컨트롤 스타일
- `public/assets/css/published-page.css`: 공개 캔버스와 블록 스타일
- `public/assets/js/common-layer-fit.js`: 공통 영역 원점·배율
- `public/assets/js/space-effects.js`, `public/assets/css/weather-effects.css`: 비·눈

Google Fonts 호스트는 `fonts.googleapis.com`과 `fonts.gstatic.com`만 필요한 CSP 항목에 허용했다. 운영 CSP에 임의의 인라인 스크립트나 `unsafe-inline`을 추가하지 않는다.

## 검증과 재실행

- PHP 8.3 문법: 83개 파일 통과.
- `tests/page-editor.test.cjs`, `navigation.test.cjs`, `community-chat.test.cjs`, `myroom.test.cjs`: 회귀 검사 통과.
- `tests/runtime-review.php`: 별도 임시 DB와 테스트 회원·서버로 인증 HTTP/거래/권한 등을 확인한다. 종료 시 해당 임시 DB만 삭제한다.
- `tests/cms-ui-browser.test.cjs`: 실제 인증 HTML fixture로 관리자 21개 화면, 컨트롤 스타일, 자유 배치·레이어·hover·비 효과 확인.
- `tests/live-layout-browser.test.cjs`: 당시 실제 홈 블록 4개와 공통 블록 2개의 편집/공개 배치 비교 통과. 해당 수치는 현재 문서가 바뀌면 달라질 수 있다.

테스트 도구와 브라우저는 로컬 `.review-tools`에 있다. 이 폴더는 Git에서 제외된다. 브라우저 검사에는 Playwright/Chromium과 최신 HTML fixture가 필요하다. 실제 배치 비교용 스타일 주입에서만 테스트 컨텍스트 CSP 우회를 사용한다.

PowerShell에서 PHP 테스트를 컨테이너로 전달할 때는 한글 손실을 막기 위해 다음 설정을 먼저 적용한다.

```powershell
$OutputEncoding = [System.Text.UTF8Encoding]::new($false)
```

테스트 실패를 기존 사용자 DB 초기화나 관리자 비밀번호 재설정으로 해결하지 않는다. 문서만 수정하는 작업에서는 기능 테스트를 불필요하게 반복하지 않는다.

## 남은 범위

- 전체 기기별 실사용, 장시간 채팅·대용량 목록, 카페24 실서버 검증
- 캐릭터 관계/페어, 성장 단계별 프로필 이력, 비밀번호 찾기, 읽음·알림·차단, 일반 파일 첨부
- 다중 블록 선택·그룹화·정렬 가이드와 페이지 초안/공개 분리
- 기능별 미완료 사항은 `FEATURE_CHECKLIST.md` 참고. ‘모든 버그 해결’ 또는 전체 배포 완료라고 단정하지 않는다.

## 최신 점검 기록

- [CMS 배치·스타일](CMS_LAYOUT_REVIEW_2026-10-14.md)
- [편집기·캐릭터 항목](EDITOR_CHARACTER_REVIEW_2026-10-14.md)
- [커뮤니티 기능](COMMUNITY_FUNCTION_REVIEW_2026-10-14.md)
- [메뉴·내비게이션](NAVIGATION_REVIEW_2026-10-14.md)

옛 우주 SF 장식, 강제 모바일 흐름 배치, 특정 로컬 글꼴 중심의 디자인 제안은 최신 사용자 요구를 대체하지 않는다. 저장된 문서와 최신 요구를 기준으로 작업한다.
