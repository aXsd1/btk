<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}
require_once 'api/connection.php';
require_once 'api/helpers.php';

$user = btk_current_user($conn);
if (!$user) {
    session_destroy();
    header("Location: login.html");
    exit;
}

$departments = btk_get_departments();
$roles = btk_get_roles();
$userLevel = btk_get_user_level($user);
$isManager = btk_is_manager($user);
$canViewPanel = btk_can_access_panel($user);
$isActiveMember = (int)$user['is_active_member'] === 1;
$roleLabel = $roles[$user['club_role']] ?? 'Üye';
$levelLabel = btk_level_label($userLevel);
$deptLabel = $user['department'] ? ($departments[$user['department']] ?? $user['department']) : 'Kulüp Geneli / Atanmamış';
$conn->close();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/jpeg" href="assets/img/btk_logo.jpg">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/profile.css">
    <title>Profilim - KBÜ BTK</title>
</head>
<body>
    <header class="container">
        <div class="header-inner">
            <a href="index.html" class="logo">
                <div class="logo-icon"><img src="assets/img/btk_logo.jpg" alt="KBÜ BTK Logo"></div>
                <span class="logo-text">KBÜ BTK</span>
            </a>
            <nav>
                <ul>
                    <li><a href="index.html">Ana Sayfa</a></li>
                    <li><a href="index.html#etkinlikler">Etkinlikler</a></li>
                    <li><a href="index.html#birimler">Birimler</a></li>
                    <li><a href="index.html#iletisim">İletişim</a></li>
                </ul>
            </nav>
            <div class="header-actions">
                <?php if ($isManager): ?>
                    <a href="admin.php" class="btn btn-primary">Yönetim Paneli</a>
                <?php elseif ($canViewPanel): ?>
                    <a href="admin.php" class="btn btn-primary">Üye Listesi</a>
                <?php endif; ?>
                <a href="api/logout.php" class="btn btn-outline">Çıkış Yap</a>
            </div>
        </div>
    </header>

    <main class="container profile-container">
        <div class="profile-header">
            <div class="profile-avatar">
                <?php echo htmlspecialchars(mb_substr($user['name'], 0, 1) . mb_substr($user['surname'], 0, 1)); ?>
            </div>
            <div class="profile-info">
                <h1><?php echo htmlspecialchars($user['name'] . ' ' . $user['surname']); ?></h1>
                <p><?php echo htmlspecialchars($user['email']); ?></p>
                <div class="profile-badges">
                    <span class="badge <?php echo $isManager ? 'admin' : ''; ?>"><?php echo htmlspecialchars($levelLabel); ?></span>
                    <span class="badge <?php echo $isActiveMember ? 'active-member' : 'standard-member'; ?>">
                        <?php echo $isActiveMember ? 'Aktif Üye' : 'Kulüp Üyesi'; ?>
                    </span>
                    <?php if ($user['department']): ?>
                        <span class="badge dept"><?php echo htmlspecialchars($deptLabel); ?> Birimi</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="profile-body">
            <h3 class="section-subtitle">Üyelik ve Birim Bilgileri</h3>

            <div class="profile-details-grid">
                <div class="detail-item">
                    <span>İsim Soyisim</span>
                    <strong><?php echo htmlspecialchars($user['name'] . ' ' . $user['surname']); ?></strong>
                </div>
                <div class="detail-item">
                    <span>E-posta</span>
                    <strong><?php echo htmlspecialchars($user['email']); ?></strong>
                </div>
                <div class="detail-item">
                    <span>Kulüp Üyelik Durumu</span>
                    <strong><?php echo $isActiveMember ? 'Aktif Üye (Görevlendirme Havuzunda)' : 'Standart Kulüp Üyesi'; ?></strong>
                </div>
                <div class="detail-item">
                    <span>Birim &amp; Yetki Seviyesi</span>
                    <strong><?php echo htmlspecialchars($levelLabel . ($user['department'] ? " • {$deptLabel}" : '')); ?></strong>
                </div>
            </div>

            <!-- Haftalık Ders Programı Bölümü -->
            <div class="profile-section">
                <div class="profile-section-head">
                    <div>
                        <h3 class="section-subtitle" style="margin-bottom:4px;">Haftalık Ders Programım</h3>
                        <p class="section-hint">
                            <?php if ($isActiveMember || $isManager): ?>
                                Dolu (derste) olduğunuz saatlere tıklayarak işaretleyin. Boş bıraktığınız saatler görevlendirmelerde <strong>Müsait</strong> olarak görünecektir.
                            <?php else: ?>
                                Ders programı eklemek için yöneticiler tarafından <strong>Aktif Üye</strong> olarak sınıflandırılmanız gerekir.
                            <?php endif; ?>
                        </p>
                    </div>
                    <?php if ($isActiveMember || $isManager): ?>
                        <div class="course-input-wrap">
                            <input type="text" id="myCourseName" class="form-control" placeholder="Ders adı (ör. Veri Yapıları)" value="Ders">
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($isActiveMember || $isManager): ?>
                    <div class="schedule-table-wrap">
                        <table class="schedule-table" id="myScheduleTable">
                            <thead>
                                <tr>
                                    <th>Saat</th>
                                    <th>Pazartesi</th>
                                    <th>Salı</th>
                                    <th>Çarşamba</th>
                                    <th>Perşembe</th>
                                    <th>Cuma</th>
                                    <th>Cumartesi</th>
                                    <th>Pazar</th>
                                </tr>
                            </thead>
                            <tbody id="myScheduleBody"></tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Atanan Görevler Bölümü -->
            <div class="profile-section">
                <h3 class="section-subtitle">Bana Tahsis Edilen Görevler</h3>
                <div id="myTasksList" class="my-tasks-list">
                    <p class="section-hint">Görevler yükleniyor...</p>
                </div>
            </div>
        </div>
    </main>

    <script>
        const CAN_EDIT_SCHEDULE = <?php echo ($isActiveMember || $isManager) ? 'true' : 'false'; ?>;
        const MY_USER_ID = <?php echo (int)$user['id']; ?>;

        document.addEventListener('DOMContentLoaded', () => {
            if (CAN_EDIT_SCHEDULE) {
                loadMySchedule();
            }
            loadMyTasks();
        });

        async function loadMySchedule() {
            const res = await fetch(`api/schedule_api.php?action=get&user_id=${MY_USER_ID}`);
            const data = await res.json();
            const busyMap = {};
            if (data.status === 'success') {
                data.slots.forEach(s => {
                    busyMap[`${s.day_of_week}_${s.hour}`] = s.course_name;
                });
            }
            renderScheduleGrid(busyMap);
        }

        function renderScheduleGrid(busyMap) {
            const tbody = document.getElementById('myScheduleBody');
            if (!tbody) return;
            let html = '';
            for (let h = 8; h <= 19; h++) {
                const label = `${String(h).padStart(2, '0')}:00 - ${String(h + 1).padStart(2, '0')}:00`;
                html += `<tr><td class="hour-col">${label}</td>`;
                for (let d = 1; d <= 7; d++) {
                    const key = `${d}_${h}`;
                    const course = busyMap[key];
                    if (course) {
                        html += `<td class="slot-cell busy" onclick="toggleMySlot(${d}, ${h})"><span class="slot-tag">${escapeHtml(course)}</span></td>`;
                    } else {
                        html += `<td class="slot-cell free" onclick="toggleMySlot(${d}, ${h})"><span class="slot-free-text">Müsait</span></td>`;
                    }
                }
                html += `</tr>`;
            }
            tbody.innerHTML = html;
        }

        async function toggleMySlot(day, hour) {
            const courseName = document.getElementById('myCourseName')?.value || 'Ders';
            const fd = new FormData();
            fd.append('action', 'toggle_slot');
            fd.append('user_id', MY_USER_ID);
            fd.append('day_of_week', day);
            fd.append('hour', hour);
            fd.append('course_name', courseName);

            const res = await fetch('api/schedule_api.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (data.status === 'success') {
                loadMySchedule();
            } else {
                alert(data.message);
            }
        }

        async function loadMyTasks() {
            const container = document.getElementById('myTasksList');
            const res = await fetch('api/tasks_api.php?action=my_tasks');
            const data = await res.json();
            if (data.status !== 'success' || data.data.length === 0) {
                container.innerHTML = '<p class="section-hint">Henüz size atanmış bir görev bulunmuyor.</p>';
                return;
            }
            container.innerHTML = data.data.map(t => `
                <div class="my-task-card">
                    <div class="my-task-top">
                        <strong>${escapeHtml(t.title)}</strong>
                        <span class="badge admin">${escapeHtml(t.formatted_range)}</span>
                    </div>
                    <div class="my-task-meta">${escapeHtml(t.date_pretty)} • ${escapeHtml(t.department_label)} Birimi</div>
                    ${t.description ? `<p class="my-task-desc">${escapeHtml(t.description)}</p>` : ''}
                </div>
            `).join('');
        }

        function escapeHtml(str) {
            const d = document.createElement('div');
            d.textContent = str ?? '';
            return d.innerHTML;
        }
    </script>
</body>
</html>
