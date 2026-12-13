# EOINGTI SMS Center 1.1.1

대한바둑협회에서 사용하던 문자관리 패키지를 독립 설치형 WordPress 플러그인으로 정리했습니다. 별도 테마나 WooCommerce 없이 설치할 수 있습니다.

## 1.1.1 표시 보정

운영 사이트의 기존 관리자 스타일이 body 글꼴을 강제로 지정할 때 공통킷 Pretendard가 상속되지 않는 문제를 수정했습니다. 문자관리 헤더·본문 컨테이너에 공통킷 글꼴을 직접 지정합니다. 다른 관리자 화면·사이트 공개 화면의 글꼴이나 공통킷 원본은 수정하지 않습니다. 1.1.0 이후 문자 발송·NHN·데이터 처리 기능은 변경하지 않았습니다.

## 포함된 주요 변경

- NalApps WordPress Plugin Standard v4.7.0의 공통 관리자 디자인, Pretendard 타이포그래피 및 PC·모바일 화면 적용
- 문자 작성, 주소록, 발송 내역, NHN 연결 네 화면 통일
- SMS/LMS 바이트 안내, 제목 입력, 발송 미리보기·취소 및 내용만 다시 작성
- 주소록 CSV/XLSX 가져오기, 기존 번호·수신거부 유지, 수신거부 해제 시 재동의 확인
- 중복 발송 차단, 발송 직전 설정·수신거부 재확인, 결과 미확인 시 자동 재발송 금지
- 동시 설정 저장 및 오래된 폼 제출로 긴급 발송 중지가 덮이지 않도록 보호
- 미리보기 뒤 본문·수신자를 변경하면 새 미리보기 생성 전 발송 버튼 비활성화
- 손상된 결과 상태의 안전한 표시, 필수 서버 기능·XLSX·보관 정리 일정의 사이트 건강 진단
- 플러그인 목록의 NHN 연결 바로가기
- 같은 사이트의 NalApps Notifications 1.0.0-rc.5에서 검증된 NHN 문자 연결을 명시적으로 가져오기

## 설치

릴리스에 첨부된 **eoingti-sms-center-1.1.1.zip**을 다운로드하여 WordPress 관리자 → 플러그인 → 새 플러그인 추가 → 플러그인 업로드에서 설치·활성화합니다. GitHub가 제공하는 전체 저장소 Source code ZIP은 설치용 파일이 아닙니다.

PHP 8.1 이상, WordPress 6.4 이상을 요구합니다. 문자 인코딩과 암호화에 iconv 및 OpenSSL AES-256-GCM이 필요하며 XLSX에는 ZipArchive·SimpleXML이 추가로 필요합니다.

NHN 연결에서 App Key·Secret Key·등록 발신번호를 설정합니다. 지원되는 기존 연결이 있으면 가져오기 버튼을 사용할 수 있습니다. 키는 새 저장 방식으로 다시 암호화하고, 기존 알림 플러그인의 설정은 수정하지 않습니다. 새 설치와 연결 가져오기 이후 실제 발송은 꺼진 상태입니다.

## 업데이트와 운영

1.0.0 및 1.1.0-rc.1과 같은 플러그인 폴더·테이블·암호화 형식을 유지합니다. 업데이트 전에 DB와 WordPress 인증 키·salt를 함께 백업하십시오. 기존 플러그인의 교체 설치로 업데이트하며, 비활성화·제거 시 주소록과 설정을 자동 삭제하지 않습니다.

본 버전은 일반 업무·안내 SMS/LMS를 지원합니다. 광고 전용 API, 예약 문자, MMS 및 080 수신거부 서비스 연동은 포함하지 않습니다. 문자 비용은 NHN 계약에 따라 발생합니다.

정확한 설치 파일 SHA-256은 함께 첨부한 .sha256 파일, 검증 환경과 결과는 QA_REPORT.md, 승인된 사이트 적용 결과는 DEPLOYMENT.md에서 확인할 수 있습니다.

## 사용 안내와 적용 결과

- [설치·운영 안내](https://github.com/Eoingtilab/eoingti-sms-center/blob/main/OPERATIONS.md): 처음 설치, 주소록/엑셀, 문자 작성, 결과 조회와 문제 해결
- [실제 적용 기록](https://github.com/Eoingtilab/eoingti-sms-center/blob/main/DEPLOYMENT.md): new.eoingti.com 설치·활성화 및 승인된 SMS 1건 전달 완료
- [업무계획 완료 체크](https://github.com/Eoingtilab/eoingti-sms-center/blob/main/WORK_PLAN.md)
- 함께 첨부한 LICENSE.txt는 라이선스 전문입니다. OPERATIONS.md는 내려받아 보관할 수 있는 운영 안내입니다.

기존 v1.1.0 태그와 설치 ZIP은 그대로 보존합니다. 1.1.1은 글꼴 표시 보정과 버전만 바꾼 새 패키지이며, 전체 기능 검증을 반복하지 않고 변경된 표시 범위에 집중해 확인합니다. 운영 결과와 배포 도구·안내서 보완은 저장소 main에 기록합니다.


## 확정 설치 파일과 검증

- 설치 ZIP: 45,663 bytes / 17개 파일.
- SHA-256: `6d786ea2fbaa4bebc1be132bbcd8fb950264b3f65ed475f023e95eaa9ae0e69a`.
- 제품 코드: `3eb97334de85edf725daa24459035449d0037179`.
- 1.1.0의 WordPress 7.2/PHP 8.4 신규·업데이트 및 WordPress 6.4/PHP 8.1 신규 설치 통합검증 완료.
- 1.1.1 표시 보정은 WordPress 7.2/PHP 8.4에서 집중 레이아웃 52개 통과, 플러그인 PHP 경고 0개. 기록은 `tests/results/1.1.1-layout.json`.
- new.eoingti.com에 1.1.1 적용 완료. Pretendard 계산 스타일과 실제 글꼴 자산을 확인했으며 승인된 SMS 1건의 NHN 전달 완료 이력을 보존했다. 추가 시험 문자는 발송하지 않았다.
