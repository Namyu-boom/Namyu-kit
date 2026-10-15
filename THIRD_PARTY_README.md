# 외부 자산 출처 및 라이선스

이 문서는 Namyu Kit 배포 ZIP에 포함되는 외부 자산의 출처를 정리합니다. 각 자산의 저작권과 라이선스는 아래 원문 파일을 따릅니다. 이 문서가 원문 라이선스를 대체하지 않습니다.

## 포함된 웹폰트

다음 6개 글꼴은 Google Fonts에서 받은 파일을 `public/assets/fonts/`에 저장하고 `public/assets/css/core/fonts.css`에서 불러옵니다. 외부 폰트 서버에 접속하지 않습니다. 글꼴 파일의 내용은 수정하지 않았으며 저장 파일명만 URL 해시 기반으로 지정했습니다.

| 글꼴 | 포함된 고지의 저작권자 | 배포 경로의 라이선스 원문 | 원본 배포처 |
| --- | --- | --- | --- |
| Black Han Sans | Copyright 2015 The Black Han Sans Project Authors | [blackhansans-OFL.txt](public/assets/fonts/blackhansans-OFL.txt) | [Google Fonts 저장소](https://github.com/google/fonts/tree/main/ofl/blackhansans) |
| Gowun Batang | Copyright 2021 The Gowun Batang Project Authors | [gowunbatang-OFL.txt](public/assets/fonts/gowunbatang-OFL.txt) | [Google Fonts 저장소](https://github.com/google/fonts/tree/main/ofl/gowunbatang) |
| Gowun Dodum | Copyright 2021 The Gowun Dodum Project Authors | [gowundodum-OFL.txt](public/assets/fonts/gowundodum-OFL.txt) | [Google Fonts 저장소](https://github.com/google/fonts/tree/main/ofl/gowundodum) |
| Jua | Copyright 2018 The Jua Project Authors | [jua-OFL.txt](public/assets/fonts/jua-OFL.txt) | [Google Fonts 저장소](https://github.com/google/fonts/tree/main/ofl/jua) |
| Noto Sans KR | Copyright 2014–2021 Adobe, Reserved Font Name ‘Source’ | [notosanskr-OFL.txt](public/assets/fonts/notosanskr-OFL.txt) | [Google Fonts 저장소](https://github.com/google/fonts/tree/main/ofl/notosanskr) |
| Noto Serif KR | Copyright 2012 Google Inc. All Rights Reserved. | [notoserifkr-OFL.txt](public/assets/fonts/notoserifkr-OFL.txt) | [Google Fonts 저장소](https://github.com/google/fonts/tree/main/ofl/notoserifkr) |

모두 **SIL Open Font License 1.1**로 배포됩니다. 폰트 파일을 재배포할 때 위 저작권 고지와 해당 OFL 원문을 함께 유지해야 합니다. 폰트만 단독으로 판매할 수 없으며, 변경본의 Reserved Font Name 등 상세 조건은 각 원문을 확인합니다. [공식 라이선스](https://openfontlicense.org/open-font-license-official-text/) · [공식 사용 안내](https://openfontlicense.org/how-to-use-ofl-fonts/).

가져온 CSS와 파일 배포 경로는 [폰트 출처 기록](public/assets/fonts/SOURCES.md)에 있습니다. 배포 ZIP에는 이 문서, 폰트 폴더의 README, 저작권 고지가 포함된 6개 OFL 원문을 함께 넣습니다.

## 런타임 코드와 개발 도구

배포 ZIP에는 **jQuery 4.0.0 full production build**를 포함합니다. 원본은 [공식 배포 파일](https://code.jquery.com/jquery-4.0.0.min.js)이며, 파일과 저작권 헤더는 수정하지 않았습니다. 경로는 `public/assets/vendor/jquery/jquery-4.0.0.min.js`입니다. [원문 MIT 라이선스](public/assets/vendor/jquery/LICENSE.txt)와 [버전·출처·SHA-256 기록](public/assets/vendor/jquery/README.md)을 함께 유지합니다. jQuery UI와 Migrate는 포함하지 않습니다. [공식 라이선스 안내](https://jquery.com/license/).

PHP·MariaDB/MySQL·웹 서버는 호스팅 환경에서 별도로 제공되는 실행 환경이며 ZIP에 바이너리를 포함하지 않습니다.

로컬 검증용 Playwright·Chromium·jsdom·Prettier 등은 배포 ZIP에 포함하지 않습니다. 개발 도구나 컨테이너 이미지를 별도로 재배포한다면 해당 배포물에 동봉된 라이선스도 별도로 확인해야 합니다.

## 사용자 콘텐츠

회원·게시글·첨부파일·업로드 이미지·사용자 삽입 코드와 개발용 디자인 시안은 이 코드 배포 ZIP에 포함하지 않습니다. 운영 데이터를 따로 이전하거나 공개할 때에는 해당 콘텐츠의 저작권·사용 허락·출처 조건을 별도로 확인해야 합니다. 이 문서는 사용자 업로드의 사용 권한을 보증하지 않습니다.
