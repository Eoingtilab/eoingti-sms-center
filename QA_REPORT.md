# EOINGTI SMS Center QA 결과 기록

- 검증일: 2026-12-13 (KST)
- 검증 PC: ROOM-PC
- 후보: 1.1.0-rc.1
- 설치 ZIP: eoingti-sms-center-1.1.0-rc.1.zip
- 배포 후보 SHA-256: f08fe19b3dcc4534f4e479638e13b8fd7fb73fb9ba9f1cef188a8149aa018c4f
- ZIP 크기: 39,391 bytes, 15개 파일, CRC 오류 없음.
- 시험 환경: WordPress 7.2, MariaDB 11.4.10, PHP 8.4.24, Playwright/Chromium, 별도 loopback HTTP/DB. PHP 8.1.34 오프라인 호환 확인.
- 외부 요청 차단: WordPress.org 업데이트 조회와 브라우저 외부 자산 요청까지 차단. NHN 응답은 테스트용 MU 플러그인으로 대체. 실제 발송 POST 없음.

## 검증 증거

| 검사 | 결과 |
| --- | --- |
| 원본 ZIP 복구 | 제공된 v1.0.0 파일의 SHA-256 일치, 9개 파일 검증 |
| PHP 8.4.24 | 플러그인 PHP 문법 검사 7개 파일 및 오프라인 75개 검사항목 통과 |
| PHP 8.1.34 | 플러그인 PHP 문법 검사 7개 파일 및 오프라인 75개 검사항목 통과. OpenSSL DLL 경로는 기존 런타임에 맞춰 지정 |
| JavaScript | node --check 통과 |
| 1차 브라우저 검증 | 신규 ZIP 활성화, SMS/LMS 모의 발송, 수신거부, 중복 차단, 네 화면 및 모바일 등 68개 검사항목 통과 |
| 1차 PHP 경고 확인 | 플러그인 경로 자체의 PHP Fatal/Warning/Deprecated 0개 |
| 전체 기능·업데이트 브라우저 검증 | 신규 72개 + v1.0.0 업데이트 49개 통과, INTEGRATION_PASS all. 기준 소스 746d4dd9890363c016b4d18368eee2de679dd055, ZIP SHA-256 a515e2436655b79803dd737974b94365528d15dcfe2db8db88af324145dd043d |
| 최종 모바일 CSS 보정 | 기능 검증 이후 제품 CSS만 변경. 최종 ZIP 신규 설치·활성화 및 레이아웃 40개 통과, INTEGRATION_PASS layout. 390px 모바일 네 화면에서 brandTop=65, barBottom=46, 내용 폭=368, 스크롤 폭=368. 브라우저 오류 및 플러그인 PHP 경고 없음 |

## 발견 사항과 조치

1. 최초 브라우저 검사에서 실제로 저장된 주소를 화면 전환 완료 전 검사한 테스트 타이밍 오류 발생. POST 뒤 페이지 전환 대기 및 대상 행 렌더 대기로 수정.
2. 격리 환경의 WordPress.org HTTP 차단 경고를 플러그인 오류로 분류했던 테스트 경로 판별 오류 수정. 이제 wp-content/plugins/eoingti-sms-center/ 경로에서 발생한 경고만 제품 경고로 판별.
3. 실제 화면 캡처에서 기본형으로 렌더링되는 이름·그룹·장문 제목 입력폼과 전화·검색·파일 입력폼을 확인. 공통킷 원본을 수정하지 않고 명시적인 input type 및 제품 한정 스타일을 적용. 실제 입력폼 높이 40px 검증 통과.
4. 모바일 390px 캡처에서 WordPress의 스마트폰용 #wpbody 46px 상단 여백이 in_admin_header 뒤에 위치해 공통 헤더가 도구막대에 가려지는 문제 발견. 문자관리 화면의 600px 이하에서 그 여백을 #wpcontent로 이전. 공통킷 자산과 서버 기능은 변경하지 않음. 기능 검증을 무의미하게 반복하지 않고 최종 ZIP 설치 및 레이아웃 집중 검증으로 확인.

## 운영 승인 제외

실제 고객 사이트나 바둑협회 사이트를 변경하지 않았습니다. 실제 NHN 계정 연결, 실발송, 과금, 운영 사이트 배포는 실행하지 않았습니다. CDN은 QA 정책에 따라 차단했으므로 Pretendard 실제 네트워크 다운로드는 운영 환경에서 별도 확인합니다.

## 최종 증거 경로

- 전체 기능 및 업데이트: `.test-env/qa-nkhj2l2c/evidence-fresh/`, `.test-env/qa-nkhj2l2c/evidence-upgrade/` (72 + 49 = 121개).
- 최종 CSS 보정 ZIP: `.test-env/qa-il17_0at/evidence-layout/` (40개).
- 최종 제품 소스의 이전 통합 검증 이후 변경 파일은 `assets/admin.css` 하나뿐이며 스마트폰 도구막대 여백의 제품 한정 보정이다.
- 테스트 수와 실제 개발 항목 수는 별도로 집계한다.

## 배포 검증

- 릴리스: https://github.com/Eoingtilab/eoingti-sms-center/releases/tag/v1.1.0-rc.1
- 릴리스 커밋: 6977349386e19da8ecce082fdd5f7bb7a773d6f0.
- 실제 GitHub 자산 재다운로드 SHA-256 일치 확인 (2026-12-13 22:04:59 KST).
- 릴리스 이후 기록 수정은 문서만 변경한다.
