# 격리 QA 재현 방법 (ROOM-PC)

이 테스트는 운영 사이트가 아니라 저장소의 `.test-env/` 하위에 생성한 루프백 전용 임시 WordPress/MariaDB에서만 실행합니다. 실제 NHN API 호출·실발송은 하지 않습니다. 테스트 MU 플러그인이 모든 외부 WordPress HTTP 요청을 차단하고, 합성 NHN 자격 증명과 번호만 허용합니다. 브라우저의 외부 요청도 차단합니다.

## 테스트 자료

아래 파일은 기존 ROOM-PC 프로젝트 내부에 보존되어 있으며 Git에 올리지 않습니다.

| 파일 | SHA-256 |
| --- | --- |
| `incoming/eoingti-sms-center-1.0.0.zip` | `e56723ddec04ca796c1faf562741c1ebc35852671181fa0c66a740d037a1f853` |
| `.test-env/wordpress-7.2.zip` | `1c2cc8b25bf47aedc0bf5efcdd3188280cadab326ef40f2f90f84940517889a7` |
| `.test-env/mariadb-11.4.10-winx64.zip` | `fb7c76f0804321ee373daa49145f2056d2d88f321b614130adeb05a1644ea003` |

WordPress 자료는 공식 `https://wordpress.org/wordpress-7.2.zip` 및 공식 SHA-1 체크섬에서 확인했습니다. MariaDB 자료는 공식 배포본 11.4.10의 SHA-256 체크섬과 대조했습니다. 압축을 `.test-env/`에 풀어 각각 `wordpress/`, `mariadb-11.4.10-winx64/`가 존재해야 합니다. 원본 1.0.0 ZIP은 소장님이 제공한 파일을 사용합니다.

실행 도구: ROOM-PC의 Python, PHP 8.4.24 CLI(mysqli, iconv, OpenSSL, zip, SimpleXML), Node.js와 기존 Playwright Core/Chromium. 브라우저 경로는 `integration.py`에 명시된 ROOM-PC 검증 환경을 사용합니다.

## 검증 실행

저장소 루트에서 다음 순서로 실행합니다.

1. `php tests/offline.php`
2. `python tools/build_release.py` (커밋 기준; 소스 수정 중에는 `--working` 옵션)
3. `python -u tests/integration.py --mode all`

`--mode fresh`는 신규 설치만, `--mode upgrade`는 1.0.0 업그레이드만 검증합니다. `--mode layout`은 스타일만 변경했을 때 설치 ZIP 및 네 화면의 반응형·헤더 배치 회귀를 검증합니다. 기존에 완료된 검증은 실제 소스 변경이나 결함 재현이 없는 한 반복하지 않습니다.

테스트는 매 실행마다 임시 DB·임의 자격 증명·별도 루프백 포트를 사용합니다. 종료 시 QA 서버를 종료합니다. 출력의 QA_PATH 하위 `evidence-fresh/`·`evidence-upgrade/`에서 관리자 PC·모바일 화면을 확인할 수 있습니다. `debug.log`는 플러그인 자체 경고만 검사하며, 외부 네트워크 차단에 따른 WordPress.org 업데이트 조회 경고는 플러그인 결함으로 분류하지 않습니다.

## 금지 사항

실제 NHN 키, 고객 휴대폰 번호, 운영 DB 덤프를 이 테스트에 넣지 않습니다. `.test-env/`, `incoming/`, 테스트 MU 플러그인 및 QA 설정은 운영 플러그인 ZIP에 포함하지 않습니다.
