# 격리 QA 재현 방법 (ROOM-PC)

이 테스트는 운영 사이트가 아니라 저장소의 `.test-env/` 하위에 생성한 루프백 전용 임시 WordPress/MariaDB에서만 실행합니다. 실제 NHN API 호출·실발송은 하지 않습니다. 테스트 MU 플러그인이 모든 외부 WordPress HTTP 요청을 차단하고, 합성 NHN 자격 증명과 번호만 허용합니다. 브라우저의 외부 요청도 차단합니다.

## 테스트 자료

아래 파일은 기존 ROOM-PC 프로젝트 내부에 보존되어 있으며 Git에 올리지 않습니다.

| 파일 | SHA-256 |
| --- | --- |
| `incoming/eoingti-sms-center-1.0.0.zip` | `e56723ddec04ca796c1faf562741c1ebc35852671181fa0c66a740d037a1f853` |
| `.test-env/wordpress-7.2.zip` | `1c2cc8b25bf47aedc0bf5efcdd3188280cadab326ef40f2f90f84940517889a7` |
| `.test-env/wordpress-6.4.zip` | `91b2ea1843541e58baca15fa0545f098c8cc5496572e1fa08c0b5f2a630a59ed` |
| `.test-env/mariadb-11.4.10-winx64.zip` | `fb7c76f0804321ee373daa49145f2056d2d88f321b614130adeb05a1644ea003` |

WordPress 자료는 공식 `https://wordpress.org/wordpress-7.2.zip` 및 공식 SHA-1 체크섬에서 확인했습니다. MariaDB 자료는 공식 배포본 11.4.10의 SHA-256 체크섬과 대조했습니다. 압축을 `.test-env/`에 풀어 각각 `wordpress/`, `mariadb-11.4.10-winx64/`가 존재해야 합니다. 원본 1.0.0 ZIP은 소장님이 제공한 파일을 사용합니다.

최소 선언 버전 확인용 WordPress 6.4는 공식 `https://wordpress.org/wordpress-6.4.zip`과 `https://wordpress.org/wordpress-6.4.zip.sha1`에서 2026-12-13에 내려받았습니다. 공식 SHA-1 `08956590a08e09508dbdb4dc384a4c2a8e63127f` 일치와 ZIP CRC를 확인한 후 `.test-env/wordpress-6.4/`에 추출했습니다. `wp-config.php`가 없는 원본이며 파일·체크섬 출처는 `.test-env/wordpress-6.4-source.json`에 기록합니다. 기존 7.2 자료는 재다운로드하지 않았습니다.

실행 도구: ROOM-PC의 Python, PHP 8.4.24 CLI(mysqli, iconv, OpenSSL, zip, SimpleXML), Node.js와 기존 Playwright Core/Chromium. 최소 PHP 조합에는 기존 `C:\Users\maste\RemoteDev\runtime\php-8.1.34\php.exe`를 사용합니다. 해당 런타임의 mysqli DLL과 PHP 8.1.34, iconv·OpenSSL·mbstring·zip·SimpleXML 로딩을 확인했습니다. 브라우저 경로는 `integration.py`에 명시된 ROOM-PC 검증 환경을 사용합니다.

## 검증 실행

저장소 루트에서 다음 순서로 실행합니다.

1. `php tests/offline.php`
2. `python tools/build_release.py` (커밋 기준 릴리스 ZIP; 같은 버전·내용이 이미 있으면 `UNCHANGED`로 ZIP과 체크섬을 그대로 보존)
3. `python -u tests/integration.py --mode all`

릴리스 경로에 같은 버전의 다른 내용이 있으면 빌드는 기존 ZIP·체크섬을 보존하고 중단합니다. 릴리스 소스가 바뀌면 플러그인 버전을 올려야 하며 강제 덮어쓰기 옵션은 없습니다.

수정 중인 소스는 `python tools/build_release.py --working`으로 빌드합니다. 이 후보는 `artifacts/candidates/` 안에 버전과 SHA-256 앞 12자리를 포함한 별도 이름으로 생성되므로 기존 릴리스 ZIP에 영향을 주지 않습니다. 후보 검증은 `python -u tests/integration.py --mode all --archive <빌드가 출력한 후보 path>`로 실행합니다. `--archive`를 생략하면 기존 릴리스 경로를 선택하므로 수정 중인 후보를 검증할 때는 출력된 경로를 지정해야 합니다.

`--mode fresh`는 신규 설치와 발송 흐름, `--mode upgrade`는 1.0.0 업그레이드, `--mode layout`은 신규 설치와 화면 배치만 검증합니다. `--mode all`은 fresh와 upgrade를 순서대로 실행합니다. 기존에 완료된 검증은 실제 소스 변경이나 결함 재현이 없는 한 반복하지 않습니다.

설치 ZIP은 현재 플러그인 헤더의 버전에서 자동 선택하며 `--archive`로 프로젝트 내부의 특정 설치 ZIP을 지정할 수도 있습니다. `--wp-dir`에는 `.test-env/` 내부의 별도 WordPress 코어 압축 해제 디렉터리를 지정할 수 있습니다. 이 디렉터리는 `wp-config.php`가 없는 깨끗한 원본이어야 하며 실행 시 복사본에만 설치합니다. 최소 지원 WordPress 버전 검증이 필요한 경우 공식 자료와 체크섬 확인 후 해당 코어 디렉터리를 지정합니다.

`--php`는 기존 PHP 실행 파일을 선택합니다. 지정한 런타임에서는 `-n`과 해당 런타임의 확장 DLL을 위한 프로세스 한정 옵션을 사용하므로 전역 php.ini를 수정하지 않습니다. `--php`를 생략하면 현재 PATH의 PHP를 사용합니다. 최소 버전 조합 실행 명령은 `python -u tests/integration.py --mode fresh --wp-dir .test-env/wordpress-6.4 --php C:\Users\maste\RemoteDev\runtime\php-8.1.34\php.exe`입니다. 다운로드 및 모듈 확인은 통합 검증 통과를 의미하지 않으며, 실제 결과는 실행별 JSON 요약과 QA_REPORT.md에 기록합니다.

새 ZIP 활성화 후 실제 wpdb를 사용하는 `settings-concurrency.php`, `diagnostics.php`, `view-resilience.php`, `connection-import.php`를 호출합니다. 전체 모드에서는 fresh 뒤에만 한 번 호출하고, upgrade 단독 실행에서는 업그레이드 뒤에 호출합니다. layout 모드는 이 집중 검사를 실행하지 않습니다. 네 스크립트 모두 `php tests/<script>.php <wp-load.php 절대경로>` 형태이며 격리 테스트 설치만 허용합니다. 새 회귀 검사에는 오래 열린 설정 폼의 긴급 중지 덮어쓰기 방지와 작성 내용을 수정한 뒤 이전 미리보기 발송 버튼 비활성화도 포함됩니다.

테스트는 매 실행마다 임시 DB·임의 자격 증명·별도 루프백 포트를 사용합니다. 종료 시 QA 서버를 종료합니다. 출력의 QA_PATH 하위 `evidence-fresh/`·`evidence-upgrade/`·`evidence-layout/` 중 실행한 모드의 폴더에서 관리자 PC·모바일 화면을 확인할 수 있습니다. 같은 QA_PATH의 `integration-summary.json`에는 설치 ZIP 버전·SHA-256, 실제 WordPress·PHP 버전, 시나리오별 통과 여부·경과 시간·브라우저 검사항목 수를 기록합니다. 각 증거 폴더의 `browser-summary.json`에는 브라우저 실행 결과를 기록하며, 요약 파일에는 암호·API 키·쿠키를 넣지 않습니다. `debug.log`는 플러그인 자체 경고만 검사하며, 외부 네트워크 차단에 따른 WordPress.org 업데이트 조회 경고는 플러그인 결함으로 분류하지 않습니다.

## 금지 사항

실제 NHN 키, 고객 휴대폰 번호, 운영 DB 덤프를 이 테스트에 넣지 않습니다. `.test-env/`, `incoming/`, 테스트 MU 플러그인 및 QA 설정은 운영 플러그인 ZIP에 포함하지 않습니다.
