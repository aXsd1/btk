const DEPTS = {
    sosyal_medya: 'Sosyal Medya',
    iletisim: 'İletişim',
    sponsorluk: 'Sponsorluk',
    proje: 'Proje',
    etkinlik_egitim: 'Etkinlik ve Eğitim'
};

const ROLE_LEVELS = {
    uye: 1,
    birim_yardimcisi: 2,
    birim_baskani: 3,
    baskan_yardimcisi: 4,
    baskan: 5
};

let allMembers = [];
let memberSearchQuery = '';
let allEvents = [];
let calendarData = null;
let currentWeekStart = '2026-11-23';
let selectedDate = '2026-11-27';
let selectedStartHour = 12;
let selectedEndHour = 17;
// { userId: Set<number> }
let selectedAssignments = {};

document.addEventListener('DOMContentLoaded', () => {
    initTabs();
    const searchEl = document.getElementById('memberSearchInput');
    if (searchEl) {
        searchEl.addEventListener('input', (e) => {
            memberSearchQuery = e.target.value.trim().toLowerCase();
            renderMembersTable();
        });
    }

    loadMembersAndOverview();

    if ((window.CURRENT_USER_LEVEL || 0) >= 2) {
        initHourSelects();
        loadAdminEvents();
        loadWeeklyCalendar();
        loadCreatedTasks();
        bindForms();
    }
});

function initTabs() {
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
            btn.classList.add('active');
            document.getElementById(`tab-${btn.dataset.tab}`).classList.add('active');
        });
    });
}

function initHourSelects() {
    const startSel = document.getElementById('taskStartHour');
    const endSel = document.getElementById('taskEndHour');
    startSel.innerHTML = '';
    endSel.innerHTML = '';
    for (let h = 8; h <= 19; h++) {
        startSel.innerHTML += `<option value="${h}">${String(h).padStart(2, '0')}:00</option>`;
    }
    for (let h = 9; h <= 20; h++) {
        endSel.innerHTML += `<option value="${h}">${String(h).padStart(2, '0')}:00</option>`;
    }
    startSel.value = String(selectedStartHour);
    endSel.value = String(selectedEndHour);

    startSel.addEventListener('change', () => {
        selectedStartHour = parseInt(startSel.value, 10);
        if (selectedEndHour <= selectedStartHour) {
            selectedEndHour = selectedStartHour + 1;
            endSel.value = String(selectedEndHour);
        }
        renderWeeklyCalendarTable();
        renderHourlyAvailability();
    });

    endSel.addEventListener('change', () => {
        selectedEndHour = parseInt(endSel.value, 10);
        if (selectedEndHour <= selectedStartHour) {
            selectedStartHour = selectedEndHour - 1;
            startSel.value = String(selectedStartHour);
        }
        renderWeeklyCalendarTable();
        renderHourlyAvailability();
    });

    document.getElementById('taskDateSelect').addEventListener('change', (e) => {
        selectedDate = e.target.value;
        selectedAssignments = {};
        renderWeeklyCalendarTable();
        renderHourlyAvailability();
    });

    document.getElementById('taskDeptFilter').addEventListener('change', () => {
        selectedAssignments = {};
        loadWeeklyCalendar();
    });

    document.getElementById('prevWeekBtn').addEventListener('click', () => shiftWeek(-7));
    document.getElementById('nextWeekBtn').addEventListener('click', () => shiftWeek(7));
}

function shiftWeek(days) {
    const dt = new Date(currentWeekStart + 'T00:00:00');
    dt.setDate(dt.getDate() + days);
    currentWeekStart = dt.toISOString().slice(0, 10);
    selectedDate = currentWeekStart;
    selectedAssignments = {};
    loadWeeklyCalendar();
}

async function loadMembersAndOverview() {
    const res = await fetch('api/members_api.php?action=list');
    const data = await res.json();
    if (data.status !== 'success') return;
    allMembers = data.data;
    renderMembersTable();
    if ((window.CURRENT_USER_LEVEL || 0) >= 2) {
        renderOrgStructure();
        renderScheduleMemberSelect();
        renderStats();
    }
}

function renderStats() {
    const grid = document.getElementById('adminStatsGrid');
    const total = allMembers.length;
    const active = allMembers.filter(m => m.is_active_member === 1).length;
    const managers = allMembers.filter(m => m.club_role !== 'uye').length;
    grid.innerHTML = `
        <div class="stat-card"><span>Toplam Kulüp Üyesi</span><strong>${total}</strong></div>
        <div class="stat-card"><span>Aktif Üye Sayısı</span><strong>${active}</strong></div>
        <div class="stat-card"><span>Yönetici &amp; Birim Kadrosu</span><strong>${managers}</strong></div>
        <div class="stat-card"><span>Paylaşılan Etkinlik</span><strong>${allEvents.length}</strong></div>
    `;
}

function renderOrgStructure() {
    const grid = document.getElementById('orgStructureGrid');
    const baskan = allMembers.filter(m => m.club_role === 'baskan');
    const baskanYrd = allMembers.filter(m => m.club_role === 'baskan_yardimcisi');

    let html = `
        <div class="org-card">
            <h3>Kulüp Genel Yönetimi</h3>
            <div class="org-person"><span>Kulüp Başkanı</span><strong>${baskan.map(x => escapeHtml(x.name + ' ' + x.surname)).join(', ') || 'Atanmadı'}</strong></div>
            <div class="org-person"><span>Kulüp Başkan Yardımcıları</span><strong>${baskanYrd.map(x => escapeHtml(x.name + ' ' + x.surname)).join(', ') || 'Atanmadı'}</strong></div>
        </div>
    `;

    Object.entries(DEPTS).forEach(([key, label]) => {
        const head = allMembers.filter(m => m.department === key && m.club_role === 'birim_baskani');
        const vice = allMembers.filter(m => m.department === key && m.club_role === 'birim_yardimcisi');
        const count = allMembers.filter(m => m.department === key && m.is_active_member === 1).length;
        html += `
            <div class="org-card">
                <h3>${label} Birimi</h3>
                <div class="org-person"><span>Birim Başkanı</span><strong>${head.map(x => escapeHtml(x.name + ' ' + x.surname)).join(', ') || 'Atanmadı'}</strong></div>
                <div class="org-person"><span>Birim Başkan Yardımcısı</span><strong>${vice.map(x => escapeHtml(x.name + ' ' + x.surname)).join(', ') || 'Atanmadı'}</strong></div>
                <div class="org-person"><span>Aktif Üye</span><strong>${count} Kişi</strong></div>
            </div>
        `;
    });

    grid.innerHTML = html;
}

function renderMembersTable() {
    const tbody = document.getElementById('membersTableBody');
    const actorLevel = window.CURRENT_USER_LEVEL || 0;
    const actorId = window.CURRENT_USER_ID || 0;
    const isManager = actorLevel >= 2;

    const filtered = allMembers.filter(m => {
        if (!memberSearchQuery) return true;
        const haystack = [
            m.name,
            m.surname,
            m.email,
            m.department_label,
            m.role_label,
            `lv.${m.level}`,
            `seviye ${m.level}`
        ].join(' ').toLowerCase();
        return haystack.includes(memberSearchQuery);
    });

    if (filtered.length === 0) {
        tbody.innerHTML = `<tr><td colspan="${isManager ? 6 : 5}" class="muted-text" style="text-align:center; padding:20px;">Arama kriterine uygun üye bulunamadı.</td></tr>`;
        return;
    }

    tbody.innerHTML = filtered.map(m => {
        const isLower = m.level < actorLevel && m.id !== actorId;
        const canEditEverything = actorLevel === 5 || (actorLevel >= 4 && isLower);
        const canActivate = isManager && isLower && m.is_active_member === 0;
        const canAssignFirstDept = isManager && actorLevel < 4 && isLower && m.is_active_member === 1 && (!m.department || m.department === '');

        // Üyelik durumu hücresi
        let activeCell = m.is_active_member
            ? '<span class="level-badge lv-1">Aktif Üye</span>'
            : '<span class="level-badge">Standart Üye</span>';

        if (canEditEverything) {
            activeCell = `
                <button type="button" class="btn btn-sm ${m.is_active_member ? 'btn-primary' : 'btn-outline'}"
                    onclick="toggleMemberActive(${m.id}, ${m.is_active_member ? 0 : 1})">
                    ${m.is_active_member ? 'Aktif Üye (Pasif Yap)' : 'Standart Üye (Aktif Yap)'}
                </button>`;
        } else if (canActivate) {
            activeCell = `
                <button type="button" class="btn btn-sm btn-outline"
                    onclick="toggleMemberActive(${m.id}, 1)">
                    Standart Üye (Aktif Yap)
                </button>`;
        }

        // Aktif üye olmayan kullanıcılar yanında birim ve rol seçeneği gözükmesin
        let deptCell = '<span class="muted-text">—</span>';
        let roleCell = '<span class="muted-text">—</span>';
        let actionCell = '<span class="muted-text">—</span>';

        if (m.is_active_member === 1) {
            if (canEditEverything || canAssignFirstDept) {
                deptCell = `
                    <select id="dept_${m.id}">
                        <option value="">Kulüp Geneli / Yok</option>
                        ${Object.entries(DEPTS).map(([k, v]) => `<option value="${k}" ${m.department === k ? 'selected' : ''}>${v}</option>`).join('')}
                    </select>`;
            } else {
                deptCell = escapeHtml(m.department_label || '-');
            }

            if (canEditEverything) {
                const roleOptions = Object.entries({
                    uye: 'Üye',
                    birim_yardimcisi: 'Birim Başkan Yardımcısı',
                    birim_baskani: 'Birim Başkanı',
                    baskan_yardimcisi: 'Kulüp Başkan Yardımcısı',
                    baskan: 'Kulüp Başkanı'
                }).filter(([rk]) => actorLevel === 5 || (ROLE_LEVELS[rk] || 1) < actorLevel);

                roleCell = `
                    <select id="role_${m.id}">
                        ${roleOptions.map(([k, v]) => `<option value="${k}" ${m.club_role === k ? 'selected' : ''}>${v}</option>`).join('')}
                    </select>`;
            } else {
                roleCell = `${escapeHtml(m.role_label)}<input type="hidden" id="role_${m.id}" value="${escapeHtml(m.club_role)}">`;
            }

            if (canEditEverything) {
                actionCell = `<button type="button" class="btn btn-outline btn-sm" onclick="saveMemberRole(${m.id}, ${m.is_active_member})">Kaydet</button>`;
            } else if (canAssignFirstDept) {
                actionCell = `<button type="button" class="btn btn-outline btn-sm" onclick="saveMemberRole(${m.id}, 1)">Birime Ata</button>`;
            }
        }

        return `
            <tr>
                <td><strong>${escapeHtml(m.name + ' ' + m.surname)}</strong></td>
                <td>${escapeHtml(m.email)}</td>
                <td>${activeCell}</td>
                <td>${deptCell}</td>
                <td>${roleCell}</td>
                ${isManager ? `<td>${actionCell}</td>` : ''}
            </tr>
        `;
    }).join('');
}

async function toggleMemberActive(userId, newVal) {
    const fd = new FormData();
    fd.append('action', 'toggle_active');
    fd.append('user_id', userId);
    fd.append('is_active_member', newVal);
    const res = await fetch('api/members_api.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.status === 'success') {
        await loadMembersAndOverview();
        await loadWeeklyCalendar();
    } else {
        alert(data.message);
    }
}

async function saveMemberRole(userId, isActive) {
    const dept = document.getElementById(`dept_${userId}`).value;
    const role = document.getElementById(`role_${userId}`).value;
    const fd = new FormData();
    fd.append('action', 'update_role');
    fd.append('user_id', userId);
    fd.append('is_active_member', isActive);
    fd.append('department', dept);
    fd.append('club_role', role);

    const res = await fetch('api/members_api.php', { method: 'POST', body: fd });
    const data = await res.json();
    alert(data.message);
    if (data.status === 'success') {
        await loadMembersAndOverview();
        await loadWeeklyCalendar();
    }
}

/* --- DERS PROGRAMI YÖNETİMİ --- */
function renderScheduleMemberSelect() {
    const sel = document.getElementById('scheduleMemberSelect');
    const prev = sel.value;
    const activeOnes = allMembers.filter(m => m.is_active_member === 1);
    sel.innerHTML = activeOnes.map(m => `<option value="${m.id}">${escapeHtml(m.name + ' ' + m.surname)} (${escapeHtml(m.department_label)})</option>`).join('');
    if (prev && activeOnes.some(m => String(m.id) === prev)) {
        sel.value = prev;
    }
    if (sel.value) {
        loadAdminSchedule(sel.value);
    }
    sel.onchange = () => loadAdminSchedule(sel.value);
}

async function loadAdminSchedule(userId) {
    const res = await fetch(`api/schedule_api.php?action=get&user_id=${userId}`);
    const data = await res.json();
    const busyMap = {};
    if (data.status === 'success') {
        data.slots.forEach(s => { busyMap[`${s.day_of_week}_${s.hour}`] = s.course_name; });
    }
    const tbody = document.getElementById('adminScheduleBody');
    let html = '';
    for (let h = 8; h <= 19; h++) {
        const label = `${String(h).padStart(2, '0')}:00 - ${String(h + 1).padStart(2, '0')}:00`;
        html += `<tr><td class="hour-col">${label}</td>`;
        for (let d = 1; d <= 7; d++) {
            const c = busyMap[`${d}_${h}`];
            html += c
                ? `<td class="slot-cell busy" onclick="toggleAdminSlot(${userId}, ${d}, ${h})"><span class="slot-tag">${escapeHtml(c)}</span></td>`
                : `<td class="slot-cell free" onclick="toggleAdminSlot(${userId}, ${d}, ${h})"><span class="slot-free-text">Müsait</span></td>`;
        }
        html += `</tr>`;
    }
    tbody.innerHTML = html;
}

async function toggleAdminSlot(userId, day, hour) {
    const course = document.getElementById('adminCourseName').value || 'Ders';
    const fd = new FormData();
    fd.append('action', 'toggle_slot');
    fd.append('user_id', userId);
    fd.append('day_of_week', day);
    fd.append('hour', hour);
    fd.append('course_name', course);
    const res = await fetch('api/schedule_api.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.status === 'success') {
        await loadAdminSchedule(userId);
        await loadWeeklyCalendar();
    } else {
        alert(data.message);
    }
}

/* --- GÖREVLENDİRME TAKVİMİ & SAAT BAZLI TAHİSAT --- */
async function loadWeeklyCalendar() {
    const dept = document.getElementById('taskDeptFilter').value;
    const res = await fetch(`api/tasks_api.php?action=calendar&week_start=${currentWeekStart}&department=${encodeURIComponent(dept)}`);
    const data = await res.json();
    if (data.status !== 'success') return;
    calendarData = data;

    const dateSel = document.getElementById('taskDateSelect');
    dateSel.innerHTML = data.days.map(d => `<option value="${d.date}">${escapeHtml(d.label)}</option>`).join('');
    if (data.days.some(d => d.date === selectedDate)) {
        dateSel.value = selectedDate;
    } else {
        selectedDate = data.days[0].date;
        dateSel.value = selectedDate;
    }

    const first = data.days[0].short_label;
    const last = data.days[6].short_label;
    document.getElementById('weekRangeLabel').textContent = `${first} - ${last}`;

    renderWeeklyCalendarTable();
    renderHourlyAvailability();
}

function renderWeeklyCalendarTable() {
    if (!calendarData) return;
    const head = document.getElementById('weeklyCalendarHead');
    const body = document.getElementById('weeklyCalendarBody');

    head.innerHTML = `<tr><th>Saat</th>` + calendarData.days.map(d => {
        const cls = d.date === selectedDate ? 'selected-day-col' : '';
        return `<th class="${cls}">${escapeHtml(d.short_label)}<br><small>${escapeHtml(d.day_name)}</small></th>`;
    }).join('') + `</tr>`;

    let html = '';
    for (let h = 8; h <= 19; h++) {
        html += `<tr><td class="cal-hour-col">${String(h).padStart(2, '0')}:00</td>`;
        calendarData.days.forEach(d => {
            const cell = d.hours[h];
            const inRange = d.date === selectedDate && h >= selectedStartHour && h < selectedEndHour;
            const namesPreview = cell.free_members.slice(0, 4).map(m => escapeHtml(m.first_name)).join(', ')
                + (cell.free_members.length > 4 ? ` +${cell.free_members.length - 4}` : '');
            html += `
                <td class="cal-cell ${inRange ? 'in-range' : ''}" onclick="selectCalendarSlot('${d.date}', ${h})">
                    <span class="cal-free-badge">${cell.free_count} Müsait</span>
                    <div class="cal-names">${namesPreview || 'Kimse boş değil'}</div>
                </td>
            `;
        });
        html += `</tr>`;
    }
    body.innerHTML = html;
}

function selectCalendarSlot(dateStr, hour) {
    if (selectedDate !== dateStr) {
        selectedDate = dateStr;
        document.getElementById('taskDateSelect').value = dateStr;
        selectedStartHour = hour;
        selectedEndHour = Math.min(20, hour + 1);
        selectedAssignments = {};
    } else {
        // Aynı güne tıklandıysa aralığı genişlet veya başlat
        if (hour < selectedStartHour) {
            selectedStartHour = hour;
        } else {
            selectedEndHour = Math.min(20, hour + 1);
        }
    }
    document.getElementById('taskStartHour').value = String(selectedStartHour);
    document.getElementById('taskEndHour').value = String(selectedEndHour);
    renderWeeklyCalendarTable();
    renderHourlyAvailability();
}

function renderHourlyAvailability() {
    if (!calendarData) return;
    const dayObj = calendarData.days.find(d => d.date === selectedDate);
    if (!dayObj) return;

    const rangeText = `${String(selectedStartHour).padStart(2, '0')}:00 - ${String(selectedEndHour).padStart(2, '0')}:00`;
    document.getElementById('selectedRangeTitle').textContent = `Seçilen Aralık: ${dayObj.label} (${rangeText})`;

    const container = document.getElementById('hourlyAvailabilityList');
    let html = '';

    for (let h = selectedStartHour; h < selectedEndHour; h++) {
        const slot = dayObj.hours[h];
        const freeChips = slot.free_members.map(m => {
            const isSel = selectedAssignments[m.id] && selectedAssignments[m.id].has(h);
            return `<button type="button" class="member-chip ${isSel ? 'selected' : ''}" onclick="toggleAssignHour(${m.id}, ${h})">${escapeHtml(m.name)}</button>`;
        }).join('');

        const busyChips = slot.busy_members.map(m =>
            `<span class="member-chip busy" title="Derste: ${escapeHtml(m.course)}">${escapeHtml(m.name)} (Derste)</span>`
        ).join('');

        html += `
            <div class="hour-slot-box">
                <div class="hour-slot-header">
                    <span>${slot.label}</span>
                    <span>${slot.free_count} Müsait Üye</span>
                </div>
                <div class="member-chips">
                    ${freeChips || '<span class="muted-text">Bu saatte müsait üye yok.</span>'}
                    ${busyChips}
                </div>
            </div>
        `;
    }

    container.innerHTML = html;
    renderAssignmentSummary();
}

function toggleAssignHour(userId, hour) {
    if (!selectedAssignments[userId]) {
        selectedAssignments[userId] = new Set();
    }
    if (selectedAssignments[userId].has(hour)) {
        selectedAssignments[userId].delete(hour);
        if (selectedAssignments[userId].size === 0) {
            delete selectedAssignments[userId];
        }
    } else {
        selectedAssignments[userId].add(hour);
    }
    renderHourlyAvailability();
}

function formatHourRangesJs(hours) {
    const sorted = [...hours].sort((a, b) => a - b);
    if (sorted.length === 0) return '';
    const ranges = [];
    let start = sorted[0];
    let prev = sorted[0];
    for (let i = 1; i < sorted.length; i++) {
        if (sorted[i] === prev + 1) {
            prev = sorted[i];
        } else {
            ranges.push(`${String(start).padStart(2, '0')}:00 - ${String(prev + 1).padStart(2, '0')}:00`);
            start = sorted[i];
            prev = sorted[i];
        }
    }
    ranges.push(`${String(start).padStart(2, '0')}:00 - ${String(prev + 1).padStart(2, '0')}:00`);
    return ranges.join(', ');
}

function renderAssignmentSummary() {
    const box = document.getElementById('assignmentSummaryList');
    const entries = Object.entries(selectedAssignments);
    if (entries.length === 0) {
        box.innerHTML = '<p class="muted-text">Henüz kimse tahsis edilmedi. Soldaki saatlerden müsait üyelere tıklayın.</p>';
        return;
    }

    box.innerHTML = entries.map(([uid, hourSet]) => {
        const member = calendarData.members.find(m => String(m.id) === String(uid));
        const name = member ? `${member.name} ${member.surname}` : `Üye #${uid}`;
        const email = member ? member.email : '';
        const range = formatHourRangesJs(Array.from(hourSet));
        return `
            <div class="summary-item">
                <div><strong>${escapeHtml(name)}</strong><br><small>${escapeHtml(email)}</small></div>
                <span>${escapeHtml(range)}</span>
            </div>
        `;
    }).join('');
}

async function createTaskAndSendMails() {
    const title = document.getElementById('taskTitleInput').value.trim();
    const description = document.getElementById('taskDescInput').value.trim();
    const department = document.getElementById('taskDepartmentInput').value;

    const payloadAssignments = {};
    Object.entries(selectedAssignments).forEach(([uid, set]) => {
        if (set.size > 0) payloadAssignments[uid] = Array.from(set);
    });

    if (!title || Object.keys(payloadAssignments).length === 0) {
        alert('Lütfen görev başlığı girin ve en az bir üyeyi müsait olduğu saatlere tahsis edin.');
        return;
    }

    const btn = document.getElementById('createTaskBtn');
    btn.disabled = true;
    btn.textContent = 'Görev Oluşturuluyor & Mailler Gönderiliyor...';

    try {
        const res = await fetch('api/tasks_api.php?action=create', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                title,
                description,
                department,
                task_date: selectedDate,
                start_hour: selectedStartHour,
                end_hour: selectedEndHour,
                assignments: payloadAssignments
            })
        });
        const data = await res.json();
        alert(data.message);
        if (data.status === 'success') {
            selectedAssignments = {};
            document.getElementById('taskTitleInput').value = '';
            document.getElementById('taskDescInput').value = '';
            renderHourlyAvailability();
            loadCreatedTasks();
        }
    } finally {
        btn.disabled = false;
        btn.textContent = 'Görevi Oluştur ve Mailleri Gönder';
    }
}

async function loadCreatedTasks() {
    const res = await fetch('api/tasks_api.php?action=list');
    const data = await res.json();
    const container = document.getElementById('createdTasksList');
    if (data.status !== 'success' || data.data.length === 0) {
        container.innerHTML = '<p class="muted-text">Henüz oluşturulmuş görev bulunmuyor.</p>';
        return;
    }

    container.innerHTML = data.data.map(t => `
        <div class="created-task-card">
            <div class="created-task-header">
                <h4>${escapeHtml(t.title)}</h4>
                <button type="button" class="btn btn-primary btn-sm" onclick="deleteTask(${Number(t.id)}, this)">Sil</button>
            </div>
            <div class="muted-text">${escapeHtml(t.date_pretty)} • ${escapeHtml(t.time_range)} • ${escapeHtml(t.department_label)}</div>
            ${t.description ? `<p style="font-size:13px; margin-top:6px;">${escapeHtml(t.description)}</p>` : ''}
            <div style="margin-top:10px;">
                ${t.assignments.map(a => `
                    <div class="mail-log-pill">
                        <strong>${escapeHtml(a.name + ' ' + a.surname)}</strong> (${escapeHtml(a.email)}) → <strong>${escapeHtml(a.formatted_range)}</strong>
                        <div class="muted-text">Mail Durumu: ${Number(a.email_sent) === 1 ? 'Gönderildi' : 'Gönderilemedi'}</div>
                    </div>
                `).join('')}
            </div>
        </div>
    `).join('');
}

async function deleteTask(id, btn) {
    if (!confirm('Bu görevi silmek ve görevli kullanıcılara iptal e-postası göndermek istediğinize emin misiniz?')) return;
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Siliniyor...';
    }
    try {
        const fd = new FormData();
        fd.append('action', 'delete');
        fd.append('id', id);
        const res = await fetch('api/tasks_api.php', { method: 'POST', body: fd });
        const data = await res.json();
        alert(data.message);
        if (data.status === 'success') {
            loadCreatedTasks();
        }
    } catch (err) {
        alert('Görev silinirken bir hata oluştu.');
    } finally {
        if (btn && document.body.contains(btn)) {
            btn.disabled = false;
            btn.textContent = 'Sil';
        }
    }
}

/* --- ETKİNLİK PAYLAŞIMI --- */
async function loadAdminEvents() {
    const res = await fetch('api/events_admin_api.php?action=list');
    const data = await res.json();
    if (data.status !== 'success') return;
    allEvents = data.data;
    renderStats();

    const list = document.getElementById('adminEventsList');
    if (allEvents.length === 0) {
        list.innerHTML = '<p class="muted-text">Henüz etkinlik yok.</p>';
        return;
    }

    list.innerHTML = allEvents.map(ev => `
        <div class="admin-event-row">
            <div>
                <strong>${escapeHtml(ev.event_name)}</strong>
                <div class="muted-text">${escapeHtml(ev.event_date)}</div>
                <p style="font-size:13px; margin-top:4px;">${escapeHtml(ev.event_des)}</p>
            </div>
            <div style="display:flex; gap:6px; flex-shrink:0;">
                <button type="button" class="btn btn-outline btn-sm" onclick="editEvent(${ev.id})">Düzenle</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="deleteEvent(${ev.id})">Sil</button>
            </div>
        </div>
    `).join('');
}

function editEvent(id) {
    const ev = allEvents.find(e => Number(e.id) === Number(id));
    if (!ev) return;
    document.getElementById('edit_event_id').value = ev.id;
    document.getElementById('ev_name').value = ev.event_name;
    document.getElementById('ev_date').value = ev.event_date.replace(' ', 'T').slice(0, 16);
    document.getElementById('ev_des').value = ev.event_des;
    document.getElementById('ev_url').value = ev.event_url || '';
    document.getElementById('ev_page').value = ev.event_page || '';
    document.getElementById('eventFormTitle').textContent = 'Etkinliği Düzenle';
    document.getElementById('saveEventBtn').textContent = 'Değişiklikleri Kaydet';
    document.getElementById('cancelEventEditBtn').style.display = 'inline-block';
}

function resetEventForm() {
    document.getElementById('adminEventForm').reset();
    document.getElementById('edit_event_id').value = '';
    document.getElementById('eventFormTitle').textContent = 'Yeni Etkinlik Paylaş';
    document.getElementById('saveEventBtn').textContent = 'Etkinliği Paylaş';
    document.getElementById('cancelEventEditBtn').style.display = 'none';
}

async function deleteEvent(id) {
    if (!confirm('Bu etkinliği silmek istediğinize emin misiniz?')) return;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    const res = await fetch('api/events_admin_api.php', { method: 'POST', body: fd });
    const data = await res.json();
    alert(data.message);
    if (data.status === 'success') loadAdminEvents();
}

function bindForms() {
    document.getElementById('createTaskBtn').addEventListener('click', createTaskAndSendMails);
    document.getElementById('cancelEventEditBtn').addEventListener('click', resetEventForm);

    document.getElementById('adminEventForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const editId = document.getElementById('edit_event_id').value;
        const fd = new FormData();
        fd.append('action', editId ? 'update' : 'create');
        if (editId) fd.append('id', editId);
        fd.append('event_name', document.getElementById('ev_name').value);
        fd.append('event_date', document.getElementById('ev_date').value);
        fd.append('event_des', document.getElementById('ev_des').value);
        fd.append('event_url', document.getElementById('ev_url').value);
        fd.append('event_page', document.getElementById('ev_page').value);
        const fileInput = document.getElementById('ev_image');
        if (fileInput.files[0]) {
            fd.append('event_image', fileInput.files[0]);
        }

        const res = await fetch('api/events_admin_api.php', { method: 'POST', body: fd });
        const data = await res.json();
        alert(data.message);
        if (data.status === 'success') {
            resetEventForm();
            loadAdminEvents();
        }
    });

    document.getElementById('toggleNewMemberFormBtn').addEventListener('click', () => {
        const f = document.getElementById('newMemberForm');
        f.style.display = f.style.display === 'none' ? 'block' : 'none';
    });

    document.getElementById('newMemberForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData();
        fd.append('action', 'create_member');
        fd.append('name', document.getElementById('nm_name').value);
        fd.append('surname', document.getElementById('nm_surname').value);
        fd.append('email', document.getElementById('nm_email').value);
        fd.append('password', document.getElementById('nm_password').value);
        fd.append('department', document.getElementById('nm_dept').value);
        fd.append('club_role', document.getElementById('nm_role').value);
        fd.append('is_active_member', document.getElementById('nm_active').value);

        const res = await fetch('api/members_api.php', { method: 'POST', body: fd });
        const data = await res.json();
        alert(data.message);
        if (data.status === 'success') {
            e.target.reset();
            e.target.style.display = 'none';
            await loadMembersAndOverview();
            await loadWeeklyCalendar();
        }
    });
}

function escapeHtml(str) {
    const d = document.createElement('div');
    d.textContent = str ?? '';
    return d.innerHTML;
}
