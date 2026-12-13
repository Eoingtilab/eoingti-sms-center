# EOINGTI SMS Center QA 결과 기록

- 검증일: 2026-12-13 (KST)
- 검증 PC: ROOM-PC
## 이전 RC 검증 기록

아래 RC 기록은 당시 실행 결과를 보존한 것입니다. 최종 1.1.0 및 운영 적용 결과는 뒤의 별도 절을 기준으로 합니다.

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

## 이전 RC 시점의 운영 승인 제외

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


## 최종 1.1.0 통합 검증 (2026-12-13)

- 실행: ROOM-PC, 22:23:21~22:30:35 KST. 제품 코드 b95c8ed, 이후 문서만 수정.
- 설치 ZIP: eoingti-sms-center-1.1.0.zip, 45,392 bytes, 17개 파일.
- SHA-256: `8ace1e240d757edd987ca5a9fc7456b28e4f71e297d6a8a45fba2ddee64204c7`.
- 기존 RC 검증은 재실행하지 않았다. F16~F23 추가 구현을 포함한 최종 ZIP으로 한 차례의 묶음 검증을 실행했다.
- PHP 8.4 문법 검사 9개 파일, JavaScript 문법 검사, Python 구문 검사 및 오프라인 75개 검사항목 통과.

| 최종 환경 | 실제 결과 |
| --- | --- |
| WordPress 7.2 / PHP 8.4.24 / MariaDB 11.4.10 | 신규 87개 + 1.0.0 업데이트 53개 브라우저 검사항목 통과. INTEGRATION_PASS all |
| WordPress 6.4 / PHP 8.1.34 / MariaDB 11.4.10 | 선언된 최소 버전 신규 설치 87개 브라우저 검사항목 통과. INTEGRATION_PASS fresh |
| 각 환경의 추가 실제 wpdb 검사 | 설정 동시 저장 19개, 사이트 건강 11개, 손상 상태 렌더링, 기존 연결 가져오기 22개 통과 |
| 브라우저 및 PHP | 두 환경 모두 브라우저 page error 및 플러그인 자체 PHP 경고 0개 |
| 모바일 | 네 화면 내용 가로 넘침 없음, 헤더 brandTop=65 / toolbar bottom=46. 최종 모바일 문자 작성 캡처 직접 확인 |

검사에는 미리보기 변경 후 발송 차단, 긴급 중지의 오래된 폼/CAS 보호, 수신거부·중복 차단, 기존 데이터 보존, 검증된 기존 연결의 새 암호화 저장, 가져오기 후 발송 OFF, 원본 설정 불변이 포함된다. 기존 연결 검사에서 발신번호 GET 1회 외에 문자 발송 호출은 없었다.

격리 QA의 모든 NHN 응답은 모의 응답이며 외부 HTTP와 자산 요청을 차단했다. 이 결과를 실제 통신사 전달 성공이나 운영 실발송으로 해석하지 않는다. 실제 운영 설치와 승인된 1건 발송은 DEPLOYMENT.md에 따로 기록한다.

### 최종 증거

- 현재 버전 및 업데이트: `.test-env/qa-xgbhk50w/integration-summary.json`과 해당 evidence-fresh/evidence-upgrade.
- 최소 지원 버전: `.test-env/qa-kibo4ea4/integration-summary.json`과 해당 evidence-fresh.
- 공개 가능한 실행 요약은 `tests/results/1.1.0-wp72.json`, `tests/results/1.1.0-wp64.json`에 보관한다. 자격 증명·원문 전화번호·운영 데이터는 포함하지 않는다.


## 배포 도구 및 운영 화면 보완

### F24 설치 ZIP 보존

- ROOM-PC에서 확정된 동일 ZIP 재빌드 시 UNCHANGED를 반환하고 ZIP·체크섬 파일의 내용과 수정 시각을 유지함을 확인.
- 프로젝트 내부 임시 폴더의 같은 이름·다른 내용 충돌 시 명확히 중단하고 기존 ZIP·체크섬 보존 확인.
- 작업 중 후보 ZIP은 artifacts/candidates 아래 버전·해시 이름으로 분리됨을 확인.
- 위 필수 확인 3건 외에 제품 전체 통합검증은 반복하지 않음. 기존 1.1.0 설치 파일과 태그 유지.

### F25 운영 사이트 글꼴 충돌

운영 설치 후 실제 화면에서 헤더·본문 글꼴이 Segoe UI로 계산되는 현상을 확인했다. 읽기 전용 CSSOM 확인 결과 사이트의 inline `body.wp-admin` 글꼴 강제 선언이 공통킷 body 글꼴보다 우선했다. 버튼은 직접 선언된 Pretendard를 유지하고 있었다.

1.1.1에서는 제품 .esms와 .esms-header 컨테이너에 공통킷의 동일 글꼴 스택을 직접 지정했다. 새 !important·전체 선택자·사이트 전체 body 변경은 추가하지 않았고, 공통킷 원본·아이콘·문자 전송 기능은 유지했다. 버전/변경 기록과 제품 CSS 외에 런타임 변경은 없다. 집중 레이아웃 실행 결과와 운영 재확인은 아래에 기록한다.


운영 재확인에서는 1.1.1 버전 표시, 문자관리 헤더·본문의 Pretendard Variable 계산 스타일, dashicons 유지 및 실제 Pretendard woff2 자산 7개를 확인했다. 기존 발송 #1은 전달 완료 1 / 실패 0 / 미확인 0을 유지했다. 새 시험 문자를 보내지 않았다.

처음 시작한 1.1.1 layout 실행 `.test-env/qa-r0s1zcxl`은 ROOM-PC 연결 중단 전 WordPress 코어 준비 단계에서 중단됐다. 재연결 후 해당 프로세스·완료 시각·브라우저 결과·증거 폴더가 없음을 확인했다. 이를 통과로 처리하지 않았다. 동결 ZIP을 변경하지 않고 미완료인 layout 범위만 1회 재개했으며, 전체 기능 통합 검증은 반복하지 않았다. 원래 중단된 실행 폴더를 증거로 보존한다.

### 1.1.1 표시 보정 최종 결과

- 실행: 2026-12-13 23:26:01~23:27:57 KST, ROOM-PC. WordPress 7.2 / PHP 8.4.24 / MariaDB 11.4.10, loopback 및 NHN 모의 응답.
- 동결 설치 ZIP SHA-256: `6d786ea2fbaa4bebc1be132bbcd8fb950264b3f65ed475f023e95eaa9ae0e69a`, 45,663 bytes / 17개 파일. 재빌드·제품 수정 없음.
- `INTEGRATION_PASS layout`, exit 0. 브라우저 표시 검사 52개 통과, 플러그인 PHP 경고 0개.
- 네 화면의 Pretendard 상속 충돌 회귀, 기존 body의 Segoe UI 유지, dashicons 유지, PC/모바일 폭·상단 도구막대 겹침·화면 한정 스타일 적용을 확인.
- 완료 요약: `tests/results/1.1.1-layout.json`. 원본은 `.test-env/qa-3ozs4ur1/integration-summary.json`, 화면 근거는 해당 `evidence-layout/`에 보관.
- 이 검사는 1.1.1 표시 변경에 한정한다. 1.1.0 전체 기능 검증 결과 및 승인된 운영 SMS 1건 결과를 그대로 사용한다.
