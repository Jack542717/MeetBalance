/**
 * MeetBalance 프론트엔드
 *
 * 순수 JavaScript로 구현한다.
 * React, Vue 등 프론트엔드 프레임워크는 사용하지 않는다.
 *
 * 모든 API 요청은 리버스 프록시를 통해 전달한다.
 */

'use strict';

// 서비스별 API 경로
const API = {
    auth: '/api/auth',
    meeting: '/api/meeting',
    recommend: '/api/recommend'
};

// 현재 로그인한 모임장 정보
let currentUser = null;

// HTML 특수문자 이스케이프: 사용자 입력값 출력 시 XSS 방지
function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, character => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    })[character]);
}

/**
 * 백엔드 서비스에 JSON 형식의 HTTP 요청을 보내는 공통 함수.
 *
 * Nginx Reverse Proxy를 통해 Auth, Meeting, Recommend API를 호출한다.
 * 동일 출처의 세션 쿠키를 함께 전송하고 서버 응답을 JSON으로 변환한다.
 * HTTP 오류 또는 API 처리 실패 시 예외를 발생시켜 호출 함수에 전달한다.
 *
 * @param {string} url - 요청할 API 주소
 * @param {Object} options - HTTP 메서드, 헤더, 요청 본문 등의 설정
 * @returns {Promise<Object>} 서버가 반환한 JSON 데이터
 */
async function apiRequest(url, options = {}) {
    const response = await fetch(url, {
        ...options,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            ...(options.headers || {})
        }
    });

    // 서버 오류로 JSON이 아닌 응답이 반환되는 경우도 처리한다.
    const data = await response.json().catch(() => ({
        success: false,
        message: '서버 응답을 처리할 수 없습니다.'
    }));

    if (!response.ok || data.success === false) {
        throw new Error(data.message || '요청 처리 중 오류가 발생했습니다.');
    }

    return data;
}

// 결과 및 오류 메시지 표시
function showMessage(elementId, message, isError = false) {
    const element = document.getElementById(elementId);

    if (!element) return;

    element.textContent = message;
    element.className = isError
        ? 'status-message error'
        : 'status-message';
}

// 모임장 로그인 화면
function renderLogin() {
    const container = document.getElementById('leader-app');

    container.innerHTML = `
        <h3>모임장 로그인</h3>
        <p>모임을 만들고 추천 장소를 확정하려면 로그인해주세요.</p>

        <form id="login-form">
            <div class="form-group">
                <label for="login-username">아이디</label>
                <input
                    id="login-username"
                    name="username"
                    type="text"
                    autocomplete="username"
                    maxlength="50"
                    required
                >
            </div>

            <div class="form-group">
                <label for="login-password">비밀번호</label>
                <input
                    id="login-password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    required
                >
            </div>

            <div class="form-actions">
                <button class="button primary" type="submit">
                    로그인
                </button>
            </div>
        </form>

        <div id="login-message" role="status" aria-live="polite"></div>
    `;

    document.getElementById('login-form')
        .addEventListener('submit', handleLogin);
}

/**
 * 모임장 로그인 양식의 제출을 처리한다.
 *
 * 아이디와 비밀번호를 확인한 후 PHP Auth 서버에 로그인 요청을 보낸다.
 * 인증 성공 시 사용자 정보를 메모리에 보관하고 대시보드를 표시한다.
 * 요청 중 중복 제출을 막으며, 오류 발생 시 안내 메시지를 표시한다.
 *
 * @param {SubmitEvent} event - 로그인 양식 제출 이벤트
 */
async function handleLogin(event) {
    event.preventDefault();

    const username = document.getElementById('login-username').value.trim();
    const password = document.getElementById('login-password').value;

    if (!username || !password) {
        showMessage('login-message', '아이디와 비밀번호를 입력해주세요.', true);
        return;
    }

    const submitButton = event.currentTarget.querySelector('button[type="submit"]');
    submitButton.disabled = true;

    try {
        // PHP 인증 서버에 로그인 요청
        const data = await apiRequest(`${API.auth}/login.php`, {
            method: 'POST',
            body: JSON.stringify({ username, password })
        });

        // 비밀번호는 별도로 저장하지 않는다.
        currentUser = data.user;

        renderLeaderDashboard();
    } catch (error) {
        showMessage('login-message', error.message, true);
    } finally {
        submitButton.disabled = false;
    }
}

// 로그인 성공 후 모임장 대시보드
function renderLeaderDashboard() {
    const container = document.getElementById('leader-app');

    container.innerHTML = `
        <h3>모임장 대시보드</h3>

        <div class="status-message">
            ${escapeHtml(currentUser.username)}님, 환영합니다!
        </div>

        <div class="form-actions">
            <button id="create-meeting-button" class="button primary" type="button">
                + 새 모임 만들기
            </button>

            <button id="refresh-meetings-button" class="button secondary" type="button">
                목록 새로고침
            </button>

            <button id="logout-button" class="button secondary" type="button">
                로그아웃
            </button>
        </div>

        <div id="dashboard-content">
            <p>내 모임 목록을 불러오는 중입니다...</p>
        </div>
    `;

    document.getElementById('create-meeting-button')
        .addEventListener('click', renderCreateMeeting);

    document.getElementById('refresh-meetings-button')
        .addEventListener('click', loadLeaderMeetings);

    document.getElementById('logout-button')
        .addEventListener('click', handleLogout);

    loadLeaderMeetings();
}

// 로그인한 모임장이 생성한 전체 모임 조회
async function loadLeaderMeetings() {
    const container = document.getElementById('dashboard-content');
    if (!container) return;

    container.innerHTML = '<p>모임 목록을 불러오는 중입니다...</p>';

    try {
        const data = await apiRequest(`${API.meeting}/list.php`);
        const meetings = Array.isArray(data.meetings)
            ? data.meetings
            : [];

        if (meetings.length === 0) {
            container.innerHTML = `
                <div class="result-card">
                    <h3>아직 생성한 모임이 없습니다.</h3>
                    <p>새 모임 만들기를 눌러 첫 모임을 시작해 보세요.</p>
                </div>
            `;
            return;
        }

        container.innerHTML = `
            <h3>내 모임 (${meetings.length})</h3>
            <div id="leader-meeting-list">
                ${meetings.map(meeting => {
                    const complete =
                        meeting.current_count >= meeting.expected_count;

                    return `
                        <div class="result-card meeting-list-card">
                            <h3>${escapeHtml(meeting.title)}</h3>

                            <p>모임 ID: ${Number(meeting.id)}</p>
                            <p>
                                참가자:
                                <strong>
                                    ${Number(meeting.current_count)}
                                    / ${Number(meeting.expected_count)}명
                                </strong>
                            </p>
                            <p>
                                초대 코드:
                                <strong>${escapeHtml(meeting.invite_code)}</strong>
                            </p>
                            <p>
                                상태:
                                ${meeting.final_station_id
                                    ? '장소 확정'
                                    : complete ? '참가 인원 충족' : '모집 중'}
                            </p>

                            <button
                                class="button primary view-meeting-button"
                                type="button"
                                data-meeting-id="${Number(meeting.id)}"
                            >
                                참가 현황 및 모임 관리
                            </button>
                        </div>
                    `;
                }).join('')}
            </div>
        `;

        container.querySelectorAll('.view-meeting-button')
            .forEach(button => {
                button.addEventListener('click', () => {
                    const meetingId = Number(button.dataset.meetingId);

                    if (Number.isInteger(meetingId) && meetingId > 0) {
                        window.currentMeetingId = meetingId;
                        loadMeetingStatus(meetingId);
                    }
                });
            });

    } catch (error) {
        container.innerHTML = `
            <div class="result-card">
                <h3>모임 목록을 불러오지 못했습니다.</h3>
                <p>${escapeHtml(error.message)}</p>
                <button id="retry-meetings-button"
                    class="button primary" type="button">
                    다시 시도
                </button>
            </div>
        `;

        document.getElementById('retry-meetings-button')
            ?.addEventListener('click', loadLeaderMeetings);
    }
}

// 로그아웃 요청
async function handleLogout() {
    try {
        await apiRequest(`${API.auth}/logout.php`, {
            method: 'POST'
        });

        currentUser = null;
        renderLogin();
    } catch (error) {
        alert(error.message);
    }
}

// 페이지를 이동하거나 새로고침해도 Redis 로그인 세션을 복원한다.
async function restoreLeaderSession() {
    const container = document.getElementById('leader-app');
    if (!container) return;

    container.innerHTML = '<p>로그인 상태를 확인하고 있습니다...</p>';

    try {
        const data = await apiRequest(`${API.auth}/session.php`);

        if (data.logged_in && data.user) {
            currentUser = data.user;
            renderLeaderDashboard();

            // 추천 결과에서 돌아왔다면 해당 모임의 참가 현황을 연다.
            const params = new URLSearchParams(window.location.search);
            const meetingId = Number(params.get('meeting_id'));

            if (Number.isInteger(meetingId) && meetingId > 0) {
                window.currentMeetingId = meetingId;
                loadMeetingStatus(meetingId);
            }
        } else {
            currentUser = null;
            renderLogin();
        }
    } catch (error) {
        currentUser = null;
        renderLogin();
        console.warn('로그인 세션 확인 실패:', error.message);
    }
}

// 페이지 로딩 시 초기 화면 표시
document.addEventListener('DOMContentLoaded', () => {
    // 모임장 페이지에서는 Redis 로그인 세션을 먼저 확인한다.
    if (document.getElementById('leader-app')) {
        restoreLeaderSession();
    }

    // 추천 결과 페이지는 URL에서 모임 ID를 전달받는다.
    if (document.getElementById('recommendation-app')) {
        const params = new URLSearchParams(window.location.search);
        const meetingId = Number(params.get('meeting_id'));

        if (Number.isInteger(meetingId) && meetingId > 0) {
            window.currentMeetingId = meetingId;
            loadRecommendations(meetingId);
        } else {
            document.getElementById('recommendation-app').innerHTML =
                '<div class="status-message error">올바른 모임 ID가 없습니다. 모임장 페이지에서 다시 선택해 주세요.</div>';
        }
    }
});

// 모임 생성 입력 화면
function renderCreateMeeting() {
    const container = document.getElementById('dashboard-content');

    container.innerHTML = `
        <div class="result-card">
            <h3>새 모임 만들기</h3>
            <p>모임 정보를 입력하면 참가자를 초대할 수 있는 코드가 발급됩니다.</p>

            <form id="create-meeting-form">
                <div class="form-group">
                    <label for="meeting-title">모임 이름</label>
                    <input
                        id="meeting-title"
                        type="text"
                        maxlength="100"
                        placeholder="예: 토요일 대학 동기 모임"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="expected-count">예상 참가자 수</label>
                    <input
                        id="expected-count"
                        type="number"
                        min="1"
                        max="100"
                        value="4"
                        required
                    >
                </div>

                <div class="form-actions">
                    <button class="button primary" type="submit">
                        모임 생성하기
                    </button>
                </div>
            </form>

            <div id="create-meeting-message" role="status" aria-live="polite"></div>
        </div>
    `;

    document.getElementById('create-meeting-form')
        .addEventListener('submit', handleCreateMeeting);
}

/**
 * 로그인한 모임장의 새로운 모임 생성 요청을 처리한다.
 *
 * 모임 이름과 예상 참가자 수(1~100명)를 검증한 뒤 Meeting API를 호출한다.
 * 로그인 세션 쿠키는 공통 API 함수에서 함께 전송한다.
 * 생성된 모임 ID를 저장하고 참가자에게 전달할 초대 코드를 화면에 표시한다.
 * 초대 코드 복사 기능과 API 오류 처리도 수행한다.
 *
 * @param {SubmitEvent} event - 모임 생성 양식 제출 이벤트
 */
async function handleCreateMeeting(event) {
    event.preventDefault();

    const title = document.getElementById('meeting-title').value.trim();
    const expectedCount = Number(
        document.getElementById('expected-count').value
    );

    if (!title || !Number.isInteger(expectedCount)
        || expectedCount < 1 || expectedCount > 100) {
        showMessage(
            'create-meeting-message',
            '모임 이름과 올바른 예상 참가자 수를 입력해주세요.',
            true
        );
        return;
    }

    const button = event.currentTarget.querySelector('button[type="submit"]');
    button.disabled = true;

    try {
        // Redis 로그인 세션 쿠키를 포함해 PHP 모임 서버에 요청한다.
        const data = await apiRequest(`${API.meeting}/create.php`, {
            method: 'POST',
            body: JSON.stringify({
                title: title,
                expected_count: expectedCount
            })
        });

        const meeting = data.meeting;

        // 다음 단계에서 추천 및 모임 관리에 사용할 ID
        window.currentMeetingId = meeting.id;

        document.getElementById('dashboard-content').innerHTML = `
            <div class="result-card">
                <h3>모임 생성 완료!</h3>

                <div class="status-message">
                    ${escapeHtml(meeting.title)} 모임이 생성되었습니다.
                </div>

                <p>모임 ID: <strong>${Number(meeting.id)}</strong></p>
                <p>예상 참가자: <strong>${Number(meeting.expected_count)}명</strong></p>

                <p>참가자에게 아래 초대 코드를 전달해주세요.</p>

                <h2 style="font-size:36px;letter-spacing:5px;color:#0da88a">
                    ${escapeHtml(meeting.invite_code)}
                </h2>

                <div class="form-actions">
                    <button
                        id="copy-invite-code"
                        class="button primary"
                        type="button"
                    >
                        초대 코드 복사
                    </button>
                </div>

                <div id="copy-message" role="status" aria-live="polite"></div>
            </div>
        `;

        document.getElementById('copy-invite-code')
            .addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(meeting.invite_code);
                    showMessage('copy-message', '초대 코드가 복사되었습니다.');
                } catch (error) {
                    showMessage(
                        'copy-message',
                        '자동 복사에 실패했습니다. 초대 코드를 직접 복사해주세요.',
                        true
                    );
                }
            });

    } catch (error) {
        showMessage('create-meeting-message', error.message, true);
    } finally {
        button.disabled = false;
    }
}

// 참가자 첫 화면: 새 참가 또는 기존 참가 정보 조회
function renderParticipantHome() {
    const container = document.getElementById('participant-app');
    if (!container) return;

    container.innerHTML = `
        <h3>참가자 메뉴</h3>
        <p>새로운 모임에 참가하거나 기존 참가 정보를 확인할 수 있습니다.</p>

        <div class="form-actions">
            <button id="participant-new-join" class="button primary" type="button">
                새로 참가하기
            </button>
            <button id="participant-existing-lookup" class="button secondary" type="button">
                기존 참가자 조회하기
            </button>
        </div>
    `;

    document.getElementById('participant-new-join')
        .addEventListener('click', renderParticipantJoin);

    document.getElementById('participant-existing-lookup')
        .addEventListener('click', renderParticipantLookup);
}

// 기존 참가자 조회 화면
function renderParticipantLookup() {
    const container = document.getElementById('participant-app');

    container.innerHTML = `
        <h3>기존 참가자 조회</h3>
        <p>참가할 때 받은 개인 조회 코드로 모임 진행 상황을 확인하세요.</p>

        <form id="participant-lookup-form">
            <div class="form-group">
                <label for="lookup-invite-code">6자리 모임 초대 코드</label>
                <input
                    id="lookup-invite-code"
                    type="text"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    placeholder="모임 초대 코드"
                    autocomplete="off"
                    required
                >
            </div>

            <div class="form-group">
                <label for="lookup-personal-code">개인 조회 코드</label>
                <input
                    id="lookup-personal-code"
                    type="text"
                    pattern="[A-Fa-f0-9]{32}"
                    minlength="32"
                    maxlength="32"
                    placeholder="참가 시 발급받은 32자리 코드"
                    autocomplete="off"
                    spellcheck="false"
                    required
                >
            </div>

            <div class="form-actions">
                <button class="button primary" type="submit">
                    내 모임 조회하기
                </button>
                <button id="participant-back-home"
                        class="button secondary" type="button">
                    참가자 메뉴로 돌아가기
                </button>
            </div>
        </form>

        <div id="lookup-message" role="status" aria-live="polite"></div>
        <div id="lookup-result"></div>
    `;

    document.getElementById('participant-back-home')
        .addEventListener('click', renderParticipantHome);

    document.getElementById('participant-lookup-form')
        .addEventListener('submit', handleParticipantLookup);
}

/**
 * 참가자가 초대 코드와 개인 조회 코드로 자신의 모임 정보를 조회한다.
 *
 * 초대 코드는 숫자 6자리, 개인 조회 코드는 16진수 32자리인지 검증한다.
 * Meeting API에서 참가자와 모임 정보를 받아 진행 상태를 표시한다.
 * 장소 확정 여부에 따라 최종 모임 장소도 함께 안내한다.
 *
 * @param {SubmitEvent} event - 개인 조회 양식 제출 이벤트
 */
async function handleParticipantLookup(event) {
    event.preventDefault();

    const inviteCode = document.getElementById('lookup-invite-code').value.trim();
    const lookupCode = document.getElementById('lookup-personal-code').value.trim().toUpperCase();
    const button = event.currentTarget.querySelector('button[type="submit"]');
    const result = document.getElementById('lookup-result');

    if (!/^[0-9]{6}$/.test(inviteCode) || !/^[A-F0-9]{32}$/.test(lookupCode)) {
        showMessage('lookup-message', '초대 코드와 개인 조회 코드를 확인해주세요.', true);
        return;
    }

    button.disabled = true;
    result.replaceChildren();

    try {
        const data = await apiRequest(`${API.meeting}/participant-lookup-v1.8.php`, {
            method: 'POST',
            body: JSON.stringify({
                invite_code: inviteCode,
                lookup_code: lookupCode
            })
        });

        const participant = data.participant;
        const meeting = data.meeting;

        let statusText = '참가자를 기다리고 있습니다.';
        if (meeting.status === 'awaiting_confirmation') {
            statusText = '참가가 완료되어 모임장의 장소 확정을 기다리고 있습니다.';
        } else if (meeting.status === 'confirmed') {
            statusText = '최종 모임 장소가 확정되었습니다!';
        }

        const finalStation = meeting.final_station
            ? `<p>최종 모임 장소: <strong>${escapeHtml(meeting.final_station.name)}역</strong>
               (${escapeHtml(meeting.final_station.line)})</p>`
            : '<p>최종 모임 장소: 아직 확정되지 않았습니다.</p>';

        result.innerHTML = `
            <div class="result-card">
                <h3>내 모임 진행 현황</h3>
                <p>참가자: <strong>${escapeHtml(participant.name)}</strong></p>
                <p>모임: <strong>${escapeHtml(meeting.title)}</strong></p>
                <p>출발역: <strong>${escapeHtml(participant.departure_station.name)}역</strong></p>
                <p>현재 참가 인원: <strong>${Number(meeting.current_count)} / ${Number(meeting.expected_count)}명</strong></p>
                <div class="status-message">${escapeHtml(statusText)}</div>
                ${finalStation}
            </div>
        `;

        showMessage('lookup-message', '참가 정보를 불러왔습니다.');
    } catch (error) {
        showMessage('lookup-message', error.message, true);
    } finally {
        button.disabled = false;
    }
}


// 참가자 모임 참여 화면
function renderParticipantJoin() {
    const container = document.getElementById('participant-app');

    container.innerHTML = `
        <h3>모임 참가하기</h3>
        <p>모임장에게 받은 초대 코드와 자신의 출발역을 입력해주세요.</p>

        <form id="join-form">
            <div class="form-group">
                <label for="join-code">6자리 초대 코드</label>
                <input
                    id="join-code"
                    type="text"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    placeholder="예: 659274"
                    required
                >
            </div>

            <div class="form-group">
                <label for="join-name">참가자 이름</label>
                <input
                    id="join-name"
                    type="text"
                    maxlength="50"
                    placeholder="이름을 입력해주세요"
                    required
                >
            </div>

            <div class="form-group">
                <label for="station-search">출발 지하철역 검색</label>
                <input
                    id="station-search"
                    type="search"
                    placeholder="예: 서울역, 강남역, 홍대입구"
                    autocomplete="off"
                    required
                >
                <div id="station-results" class="station-results"></div>
                <input type="hidden" id="join-station">
            </div>

            <div class="form-actions">
                <button class="button primary" type="submit">
                    모임 참가하기
                </button>
            </div>
        </form>

        <div id="join-message" role="status" aria-live="polite"></div>
    `;

    document.getElementById('join-form')
        .addEventListener('submit', handleParticipantJoin);

    // 화면이 준비되면 DB의 전체 역 목록을 불러온다.
    loadStationOptions();
}

/**
 * 로그인하지 않은 참가자의 모임 참가 등록을 처리한다.
 *
 * 초대 코드, 참가자 이름, 출발역 ID를 검증한 후 Meeting API를 호출한다.
 * 등록 성공 시 발급된 개인 조회 코드의 형식을 확인하고 화면에 표시한다.
 * 요청 실패 시 오류를 안내하고 비활성화했던 제출 버튼을 복원한다.
 *
 * @param {SubmitEvent} event - 참가 등록 양식 제출 이벤트
 */
async function handleParticipantJoin(event) {
    event.preventDefault();

    const inviteCode = document.getElementById('join-code').value.trim();
    const name = document.getElementById('join-name').value.trim();
    const stationId = Number(document.getElementById('join-station').value);

    if (!/^[0-9]{6}$/.test(inviteCode) || !name ||
        !Number.isInteger(stationId) || stationId < 1) {
        showMessage(
            'join-message',
            '초대 코드, 이름, 출발역을 올바르게 입력해주세요.',
            true
        );
        return;
    }

    const button = event.currentTarget.querySelector('button[type="submit"]');
    button.disabled = true;

    try {
        // 참가자는 로그인하지 않고 모임 서버에 직접 등록 요청한다.
        const data = await apiRequest(`${API.meeting}/join-v1.8.php`, {
            method: 'POST',
            body: JSON.stringify({
                invite_code: inviteCode,
                name: name,
                departure_station_id: stationId
            })
        });

        const participant = data.participant;
        const lookupCode = String(participant.lookup_code || '');

        if (!/^[A-Fa-f0-9]{32}$/.test(lookupCode)) {
            throw new Error('개인 조회 코드가 정상적으로 발급되지 않았습니다.');
        }

        // 결과 조회 시 필요한 참가자 정보 저장
        window.currentParticipant = {
            id: participant.id,
            inviteCode: inviteCode
        };

        document.getElementById('participant-app').innerHTML = `
            <h3>모임 참가 완료!</h3>

            <div class="status-message">
                ${escapeHtml(participant.name)}님, 모임 참가가 완료되었습니다.
            </div>

            <div class="result-card">
                <p>모임: <strong>${escapeHtml(participant.meeting_title)}</strong></p>
                <p>참가자 ID: <strong>${Number(participant.id)}</strong></p>
                <p>
                    출발역:
                    <strong>${escapeHtml(participant.departure_station.name)}역</strong>
                    (${escapeHtml(participant.departure_station.line)})
                </p>
            </div>

                <div class="result-card">
                    <h3>내 개인 조회 코드</h3>
                    <p>나중에 모임 진행 상황을 확인할 때 필요합니다.</p>
                    <p><strong>초대 코드와 개인 조회 코드를 모두 보관해주세요.</strong></p>
                    <p>초대 코드: <strong>${escapeHtml(inviteCode)}</strong></p>
                    <input
                        id="issued-lookup-code"
                        type="text"
                        value="${escapeHtml(lookupCode)}"
                        readonly
                        aria-label="발급된 개인 조회 코드"
                        style="width:100%;box-sizing:border-box"
                    >
                    <div class="form-actions">
                        <button id="copy-lookup-code" class="button secondary" type="button">
                            개인 조회 코드 복사
                        </button>
                        <button id="participant-return-home" class="button secondary" type="button">
                            참가자 메뉴로 돌아가기
                        </button>
                    </div>
                    <div id="lookup-copy-message" role="status" aria-live="polite"></div>
                </div>

            <div class="form-actions">
                <button id="view-final-result" class="button primary" type="button">
                    최종 모임 장소 확인
                </button>
            </div>

            <div id="participant-result"></div>
        `;

        document.getElementById('copy-lookup-code')
            .addEventListener('click', async () => {
                try {
                    if (navigator.clipboard && window.isSecureContext) {
                        await navigator.clipboard.writeText(lookupCode);
                    } else {
                        const input = document.getElementById('issued-lookup-code');
                        input.focus();
                        input.select();

                        if (!document.execCommand('copy')) {
                            throw new Error('복사 실패');
                        }
                    }

                    showMessage('lookup-copy-message', '개인 조회 코드가 복사되었습니다.');
                } catch (error) {
                    const input = document.getElementById('issued-lookup-code');
                    input.focus();
                    input.select();
                    showMessage(
                        'lookup-copy-message',
                        '자동 복사에 실패했습니다. 선택된 코드를 직접 복사해주세요.',
                        true
                    );
                }
            });

        document.getElementById('participant-return-home')
            .addEventListener('click', renderParticipantHome);

    } catch (error) {
        showMessage('join-message', error.message, true);
    } finally {
        button.disabled = false;
    }
}

// 페이지 로딩 시 참가자 화면도 함께 표시한다.
document.addEventListener('DOMContentLoaded', () => {
    // 참가자 전용 페이지에서만 참가 화면을 생성한다.
    if (document.getElementById('participant-app')) {
        renderParticipantHome();
    }
});

// 참가자의 최종 모임 장소 조회
async function handleViewFinalResult(event) {
    const participant = window.currentParticipant;

    if (!participant) {
        alert('먼저 모임에 참가해주세요.');
        return;
    }

    const button = event.currentTarget;
    const container = document.getElementById('participant-result');

    button.disabled = true;
    container.textContent = '최종 모임 장소를 확인하고 있습니다...';

    try {
        // 초대 코드와 참가자 ID로 본인의 모임 결과 조회
        const data = await apiRequest(`${API.meeting}/result.php`, {
            method: 'POST',
            body: JSON.stringify({
                invite_code: participant.inviteCode,
                participant_id: participant.id
            })
        });

        // 모임장이 아직 최종 장소를 확정하지 않은 경우
        if (!data.is_confirmed) {
            container.innerHTML = `
                <div class="status-message">
                    ${escapeHtml(data.message)}
                </div>
                <p>모임장이 장소를 확정한 뒤 다시 확인해주세요.</p>
            `;
            return;
        }

        // 확정된 장소와 참가자별 직선거리 표시
        container.innerHTML = `
            <div class="result-card">
                <h3>최종 모임 장소</h3>

                <div class="status-message">
                    모임 장소가 확정되었습니다!
                </div>

                <h2>${escapeHtml(data.final_station.name)}역</h2>
                <p>노선: ${escapeHtml(data.final_station.line)}</p>

                <hr>

                <p>
                    참가자:
                    <strong>${escapeHtml(data.participant.name)}</strong>
                </p>

                <p>
                    출발역:
                    <strong>${escapeHtml(data.participant.departure_station.name)}역</strong>
                </p>

                <p>
                    출발역에서 모임 장소까지의 직선거리:
                    <strong>${Number(data.distance_km).toFixed(2)} km</strong>
                </p>

                <p class="notice" style="color:#718096">
                    ※ 실제 지하철 이동거리나 소요시간이 아닌 좌표 기준 직선거리입니다.
                </p>
            </div>
        `;

    } catch (error) {
        container.innerHTML = '';
        showMessage('participant-result', error.message, true);
    } finally {
        button.disabled = false;
    }
}

// 참가 완료 후 생성되는 버튼에 이벤트 연결
document.addEventListener('click', event => {
    if (event.target.id === 'view-final-result') {
        handleViewFinalResult(event);
    }
});

/**
 * 모임장이 생성한 모임의 참가 현황을 조회하여 화면에 표시한다.
 *
 * Meeting API에서 모임 정보와 참가자 목록을 가져온다.
 * 예상 인원과 현재 인원을 비교하여 미참가 인원을 계산한다.
 * 참가자가 한 명 이상 등록된 경우에만 추천 요청 버튼을 활성화한다.
 *
 * @param {number} meetingId - 조회할 모임의 ID
 */
async function loadMeetingStatus(meetingId) {
    const container = document.getElementById('dashboard-content');

    if (!Number.isInteger(Number(meetingId)) || Number(meetingId) < 1) {
        container.innerHTML = '<div class="status-message error">올바른 모임 ID가 필요합니다.</div>';
        return;
    }

    container.innerHTML = '<p>참가 현황을 불러오는 중입니다...</p>';

    try {
        // 로그인 세션을 이용해 PHP 모임 관리 API 호출
        const data = await apiRequest(
            `${API.meeting}/status.php?meeting_id=${encodeURIComponent(meetingId)}`
        );

        // 모임 정보와 참가자 목록을 추출하고 누락된 인원 정보는 응답 데이터로 보완한다.
        const meeting = data.meeting || data;
        const participants = data.participants || meeting.participants || [];
        const expectedCount = Number(meeting.expected_count ?? data.expected_count ?? 0);
        const currentCount = Number(
            meeting.current_count ?? data.current_count ?? participants.length
        );
        const missingCount = Math.max(0, expectedCount - currentCount);

        container.innerHTML = `
            <div class="result-card">
                <h3>모임 참가 현황</h3>

                <p>모임: <strong>${escapeHtml(meeting.title || data.title || '모임')}</strong></p>
                <p>참가 인원: <strong>${currentCount} / ${expectedCount}명</strong></p>
                <p>미참가 인원: <strong>${missingCount}명</strong></p>

                ${currentCount === 0
                    ? '<div class="status-message">참가자가 1명 이상 등록되어야 장소를 추천할 수 있습니다.</div>'
                    : missingCount > 0
                    ? '<div class="status-message">아직 참가하지 않은 인원이 있습니다. 현재 인원으로도 추천을 요청할 수 있습니다.</div>'
                    : '<div class="status-message">예상 참가 인원이 모두 등록되었습니다.</div>'}

                <h3>참가자 목록</h3>

                <div id="meeting-participant-list"></div>

                <div class="form-actions">
                    <button id="refresh-meeting-status" class="button primary" type="button">
                        참가 현황 새로고침
                    </button>

                    <button id="request-recommendations" class="button primary" type="button" ${currentCount === 0 ? "disabled" : ""}>
                        추천 장소 TOP 3 확인
                    </button>
                </div>
            </div>
        `;

        const list = document.getElementById('meeting-participant-list');

        if (participants.length === 0) {
            list.textContent = '아직 등록된 참가자가 없습니다.';
        } else {
            participants.forEach(participant => {
                const card = document.createElement('div');
                card.className = 'result-card';

                const station = participant.departure_station || {};

                card.innerHTML = `
                    <p>
                        <strong>${escapeHtml(participant.name)}</strong>
                        · ${escapeHtml(station.name || participant.station_name || '출발역 미확인')}
                        ${escapeHtml(station.line || participant.station_line || '')}
                    </p>
                `;

                list.appendChild(card);
            });
        }

    } catch (error) {
        container.innerHTML = `
            <div class="status-message error">
                ${escapeHtml(error.message)}
            </div>
        `;
    }
}

// 모임 참가 현황 새로고침
document.addEventListener('click', event => {
    if (event.target.id === 'refresh-meeting-status') {
        if (window.currentMeetingId) {
            loadMeetingStatus(window.currentMeetingId);
        }
    }
});

// 모임 생성 완료 화면에 참가 현황 조회 버튼을 추가한다.
// 기존 handleCreateMeeting 함수를 수정하지 않고 연결하기 위한 처리다.
document.addEventListener('click', event => {
    if (event.target.id !== 'copy-invite-code') return;

    // 초대 코드 복사 버튼을 누른 후 참가 현황 조회 버튼을 표시한다.
    const actions = event.target.closest('.form-actions');

    if (!actions || document.getElementById('view-meeting-status')) return;

    const button = document.createElement('button');
    button.id = 'view-meeting-status';
    button.className = 'button primary';
    button.type = 'button';
    button.textContent = '참가 현황 확인';

    actions.appendChild(button);
});

// 참가 현황 조회 버튼 클릭 시 실제 API 호출
document.addEventListener('click', event => {
    if (event.target.id === 'view-meeting-status') {
        if (window.currentMeetingId) {
            loadMeetingStatus(window.currentMeetingId);
        }
    }
});

/**
 * 추천된 지하철역 한 곳의 정보를 HTML 카드로 변환한다.
 *
 * 역 이름, 노선, 추천 순위, 전체 이동거리, 최대 이동거리를 표시한다.
 * 참가자별 이동거리도 함께 출력하며 문자열은 HTML 이스케이프 처리한다.
 * 최종 장소 확정 버튼에는 해당 역의 ID를 저장한다.
 *
 * @param {Object} item - 추천역과 참가자별 거리 정보
 * @returns {string} 추천 결과 카드의 HTML 문자열
 */
function renderRecommendationCard(item) {
    const stationName = escapeHtml(item.station_name || '역 이름 없음');
    const stationLine = escapeHtml(item.station_line || '');
    const rank = Number(item.rank);
    const total = Number(item.total_distance);
    const maximum = Number(item.max_distance);

    const distances = Array.isArray(item.participant_distances)
        ? item.participant_distances
        : [];

    const participantRows = distances.map(person => `
        <p>
            ${escapeHtml(person.participant_name || '참가자')}:
            <strong>${Number(person.distance_km).toFixed(2)} km</strong>
        </p>
    `).join('');

    return `
        <div class="result-card">
            <h3>${rank}위 · ${stationName}</h3>
            <p>노선: ${stationLine}</p>
            <p>전체 거리 합계: <strong>${total.toFixed(2)} km</strong></p>
            <p>가장 먼 참가자 거리: <strong>${maximum.toFixed(2)} km</strong></p>
            <div>${participantRows}</div>
            <button
                class="button primary confirm-station-button"
                type="button"
                data-station-id="${Number(item.station_id)}"
            >
                이 역으로 최종 확정
            </button>
        </div>
    `;
}

/**
 * Python FastAPI 서버에서 모임 장소 추천 결과를 가져온다.
 *
 * 모임 ID를 이용해 추천 API를 호출한다.
 * 효율성(전체 이동거리 합계 최소)과 공정성(최대 이동거리 최소)
 * 기준의 추천역을 각각 최대 3개씩 화면에 표시한다.
 * 요청 실패 시 사용자에게 오류 메시지를 안내한다.
 *
 * @param {number} meetingId - 추천 대상 모임의 ID
 */
async function loadRecommendations(meetingId) {
    const container =
        document.getElementById('recommendation-app') ||
        document.getElementById('dashboard-content');

    container.innerHTML = '<p>최적의 모임 장소를 계산하고 있습니다...</p>';

    try {
        const data = await apiRequest(
            `${API.recommend}/recommend/${encodeURIComponent(meetingId)}`
        );

        const recommendations = data.recommendations || {};
        const efficiency = recommendations.efficiency || [];
        const fairness = recommendations.fairness || [];

        container.innerHTML = `
            <div class="result-card">
                <h3>MeetBalance 추천 결과</h3>
                <p>모임: <strong>${escapeHtml(data.meeting_title || '모임')}</strong></p>
                <p>참가 인원: ${Number(data.current_count)} / ${Number(data.expected_count)}명</p>

                ${data.warning
                    ? `<div class="status-message">${escapeHtml(data.warning)}</div>`
                    : '<div class="status-message">참가자 전원이 등록되었습니다.</div>'}

                <h3>효율성 TOP 3</h3>
                <p><strong>모두의 이동거리를 줄이는 장소</strong></p>
                <p>참가자 전원의 이동거리를 더했을 때, 총 이동거리가 짧은 장소부터 추천합니다.</p>
                <div class="recommendation-grid">
                    ${efficiency.map(renderRecommendationCard).join('')}
                </div>

                <h3>공정성 TOP 3</h3>
                <p><strong>누구도 너무 멀리 가지 않는 장소</strong></p>
                <p>각 후보 역에서 가장 멀리 이동해야 하는 참가자의 거리를 비교합니다. 거리가 같다면 전체 이동거리 합계가 짧은 장소를 먼저 추천합니다.</p>
                <div class="recommendation-grid">
                    ${fairness.map(renderRecommendationCard).join('')}
                </div>

                <p class="notice" style="color:#718096">
                    ※ 실제 지하철 이동시간이 아닌 좌표 기반 직선거리입니다.
                </p>

                <div id="recommendation-message" role="status" aria-live="polite"></div>
            </div>
        `;

    } catch (error) {
        container.innerHTML = `
            <div class="status-message error">
                ${escapeHtml(error.message)}
            </div>
        `;
    }
}

// 추천 요청 버튼 클릭
document.addEventListener('click', event => {
    if (event.target.id === 'request-recommendations' && window.currentMeetingId) {
        // 모임 ID를 URL로 전달해 추천 전용 페이지로 이동한다.
        const meetingId = Number(window.currentMeetingId);
        window.location.href =
            `recommend.html?meeting_id=${encodeURIComponent(meetingId)}`;
    }
});

/**
 * 모임장이 선택한 추천역을 최종 모임 장소로 확정한다.
 *
 * 모임 ID와 역 ID를 검증하고 사용자에게 확정 여부를 재확인한다.
 * PHP Meeting 서버에 확정 요청을 보내며 서버에서 모임장 권한을 검증한다.
 * 성공 시 확정된 역 정보를 표시하고 실패 시 오류를 안내한다.
 *
 * @param {MouseEvent} event - 최종 확정 버튼 클릭 이벤트
 */
async function handleConfirmStation(event) {
    const button = event.target.closest('.confirm-station-button');
    if (!button) return;

    const meetingId = Number(window.currentMeetingId);
    const stationId = Number(button.dataset.stationId);

    if (!Number.isInteger(meetingId) || meetingId < 1 ||
        !Number.isInteger(stationId) || stationId < 1) {
        alert('모임 또는 지하철역 정보가 올바르지 않습니다.');
        return;
    }

    const stationCard = button.closest('.result-card');
    const stationName = stationCard?.querySelector('h3')?.textContent || '선택한 역';

    // 실수로 장소를 확정하지 않도록 모임장에게 재확인한다.
    if (!confirm(`${stationName}을(를) 최종 모임 장소로 확정할까요?`)) {
        return;
    }

    button.disabled = true;

    try {
        // PHP 모임 서버에서 로그인 및 모임장 권한을 검증한다.
        const data = await apiRequest(`${API.meeting}/confirm.php`, {
            method: 'POST',
            body: JSON.stringify({
                meeting_id: meetingId,
                station_id: stationId
            })
        });

        const station = data.final_station;

        // 서버에서 확정한 역 정보를 표시한다.
        const container =
        document.getElementById('recommendation-app') ||
        document.getElementById('dashboard-content');

        container.innerHTML = `
            <div class="result-card">
                <h3>최종 모임 장소 확정 완료!</h3>

                <div class="status-message">
                    모임 장소가 성공적으로 확정되었습니다.
                </div>

                <h2>${escapeHtml(station.name)}역</h2>
                <p>노선: ${escapeHtml(station.line)}</p>
                <p>모임 ID: ${meetingId}</p>

                <p>
                    참가자들은 초대 코드와 개인 조회 코드를 이용해
                    자신의 최종 모임 장소를 확인할 수 있습니다.
                </p>

                <div class="form-actions">
                    <button id="return-meeting-status" class="button primary" type="button">
                        참가 현황으로 돌아가기
                    </button>
                </div>
            </div>
        `;

    } catch (error) {
        alert(`장소 확정 실패: ${error.message}`);
        button.disabled = false;
    }
}

// 추천 결과 카드의 최종 확정 버튼 처리
document.addEventListener('click', event => {
    if (event.target.closest('.confirm-station-button')) {
        handleConfirmStation(event);
    }
});

// 장소 확정 후 참가 현황 화면으로 돌아가기
document.addEventListener('click', event => {
    if (event.target.id === 'return-meeting-status' && window.currentMeetingId) {
        // 추천 전용 페이지에서는 모임 ID를 유지한 채 모임장 페이지로 돌아간다.
        const meetingId = Number(window.currentMeetingId);

        if (document.getElementById('recommendation-app')) {
            window.location.href =
                `leader.html?meeting_id=${encodeURIComponent(meetingId)}`;
        } else {
            loadMeetingStatus(meetingId);
        }
    }
});

/**
 * 지하철역 목록을 불러와 참가자의 출발역 검색 기능을 구성한다.
 *
 * Meeting API를 통해 MySQL에 저장된 지하철역 목록을 조회한다.
 * 사용자가 입력한 검색어로 역 이름과 노선을 필터링한다.
 * 검색 결과를 선택하면 해당 역 ID를 참가 등록 양식에 저장한다.
 * 역 목록 조회 실패 시 오류 메시지를 표시한다.
 */
async function loadStationOptions() {
    const search = document.getElementById('station-search');
    const results = document.getElementById('station-results');
    const selectedStation = document.getElementById('join-station');

    if (!search || !results || !selectedStation) return;

    results.innerHTML = '<div class="station-empty">역 목록을 불러오는 중...</div>';

    try {
        const data = await apiRequest(`${API.meeting}/stations.php`);
        const stations = data.stations;

        if (!Array.isArray(stations)) {
            throw new Error('지하철역 목록 형식이 올바르지 않습니다.');
        }

        results.innerHTML = '';
        results.style.display = 'none';

        search.addEventListener('input', () => {
            const keyword = search.value.trim().toLowerCase();

            // 검색어가 바뀌면 이전에 선택한 역을 초기화한다.
            selectedStation.value = '';
            results.innerHTML = '';

            if (!keyword) {
                results.style.display = 'none';
                return;
            }

            const filtered = stations.filter(station =>
                `${station.name} ${station.line}`
                    .toLowerCase()
                    .includes(keyword)
            );

            if (filtered.length === 0) {
                results.innerHTML =
                    '<div class="station-empty">검색 결과가 없습니다.</div>';
                results.style.display = 'block';
                return;
            }

            // 검색 결과를 클릭 가능한 버튼으로 표시한다.
            filtered.forEach(station => {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'station-result-item';
                item.textContent = `${station.name} · ${station.line}`;

                item.addEventListener('click', () => {
                    selectedStation.value = station.id;
                    search.value = `${station.name} · ${station.line}`;
                    results.style.display = 'none';
                });

                results.appendChild(item);
            });

            results.style.display = 'block';
        });

        // 화면의 다른 영역을 클릭하면 검색 결과를 닫는다.
        document.addEventListener('click', event => {
            if (!search.contains(event.target) &&
                !results.contains(event.target)) {
                results.style.display = 'none';
            }
        });

    } catch (error) {
        results.innerHTML =
            '<div class="station-empty">역 목록을 불러오지 못했습니다.</div>';

        showMessage('join-message', error.message, true);
    }
}
