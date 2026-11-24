<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit;
}
require_once 'api/connection.php';
require_once 'api/helpers.php';

$user = btk_current_user($conn);
if (!$user || !btk_can_access_panel($user)) {
    header("Location: profile.php");
    exit;
}

$userLevel = btk_get_user_level($user);
$isManager = btk_is_manager($user);
$departments = btk_get_departments();
$roles = btk_get_roles();
$roleLabel = btk_level_label($userLevel);
$deptLabel = $user['department'] ? ($departments[$user['department']] ?? '') : 'Kulüp Yönetimi';
$conn->close();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yönetim Paneli - KBÜ BTK</title>
    <link rel="icon" type="image/jpeg" href="assets/img/btk_logo.jpg">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body>
    <header class="container">
        <div class="header-inner">
            <a href="index.html" class="logo">
                <div class="logo-icon"><img src="assets/img/btk_logo.jpg" alt="KBÜ BTK Logo"></div>
                <span class="logo-text">KBÜ BTK YÖNETİM</span>
            </a>
            <nav>
                <ul>
                    <li><a href="index.html">Siteye Dön</a></li>
                    <li><a href="profile.php">Profilim</a></li>
                </ul>
            </nav>
            <div class="header-actions">
                <span class="manager-pill"><?php echo htmlspecialchars($user['name'] . ' ' . $user['surname'] . ' • ' . $roleLabel); ?></span>
                <a href="api/logout.php" class="btn btn-outline">Çıkış</a>
            </div>
        </div>
    </header>

    <main class="container admin-main">
        <!-- Sekme Menüsü -->
        <div class="admin-tabs">
            <?php if ($isManager): ?>
                <button class="tab-btn active" data-tab="overview">Genel Bakış &amp; Birimler</button>
                <button class="tab-btn" data-tab="tasks">Görevlendirme Penceresi</button>
                <button class="tab-btn" data-tab="events">Etkinlik Paylaşımı</button>
                <button class="tab-btn" data-tab="members">Üyeler &amp; Roller</button>
                <button class="tab-btn" data-tab="schedules">Ders Programları</button>
            <?php else: ?>
                <button class="tab-btn active" data-tab="members">Kulüp Üye Listesi</button>
            <?php endif; ?>
        </div>

        <?php if ($isManager): ?>
        <!-- 1. GENEL BAKIŞ & BİRİMLER -->
        <section id="tab-overview" class="tab-panel active">
            <div class="stats-grid" id="adminStatsGrid"></div>

            <div class="panel-card">
                <h2>Kulüp Yönetimi ve Birim Kadroları</h2>
                <p class="panel-desc">Kulüp Başkanı, Başkan Yardımcıları ve sırasıyla Sosyal Medya, İletişim, Sponsorluk, Proje, Etkinlik ve Eğitim birimlerinin başkan ve yardımcıları.</p>
                <div class="org-grid" id="orgStructureGrid"></div>
            </div>
        </section>

        <!-- 2. GÖREVLENDİRME PENCERESİ -->
        <section id="tab-tasks" class="tab-panel">
            <div class="panel-card">
                <div class="panel-head-row">
                    <div>
                        <h2>Görevlendirme Penceresi</h2>
                        <p class="panel-desc">1 haftalık takvimden gün ve saat aralığı seçin. Her saat için müsait (dersi olmayan) üyeleri tıklayarak göreve tahsis edin; her üyeye sadece kendi görev saatlerini içeren e-posta otomatik gönderilir.</p>
                    </div>
                    <div class="week-controls">
                        <button type="button" class="btn btn-outline btn-sm" id="prevWeekBtn">← Önceki Hafta</button>
                        <span id="weekRangeLabel" class="week-label">23 - 29 Kasım 2026</span>
                        <button type="button" class="btn btn-outline btn-sm" id="nextWeekBtn">Sonraki Hafta →</button>
                    </div>
                </div>

                <div class="task-filters-row">
                    <div>
                        <label>Birim Filtresi</label>
                        <select id="taskDeptFilter" class="form-control">
                            <option value="">Tüm Birimler (Tüm Aktif Üyeler)</option>
                            <option value="sosyal_medya">Sosyal Medya</option>
                            <option value="iletisim">İletişim</option>
                            <option value="sponsorluk">Sponsorluk</option>
                            <option value="proje">Proje</option>
                            <option value="etkinlik_egitim">Etkinlik ve Eğitim</option>
                        </select>
                    </div>
                    <div>
                        <label>Görev Günü</label>
                        <select id="taskDateSelect" class="form-control"></select>
                    </div>
                    <div>
                        <label>Başlangıç Saati</label>
                        <select id="taskStartHour" class="form-control"></select>
                    </div>
                    <div>
                        <label>Bitiş Saati</label>
                        <select id="taskEndHour" class="form-control"></select>
                    </div>
                </div>

                <!-- 1 Haftalık Takvim -->
                <div class="calendar-legend">
                    <span><i class="dot free"></i> Takvim hücrelerinde o saatte <strong>müsait (boş)</strong> olan aktif üyeler gösterilir. Bir hücreye tıklayarak o günü seçebilirsiniz.</span>
                </div>
                <div class="weekly-calendar-wrap">
                    <table class="weekly-calendar" id="weeklyCalendarTable">
                        <thead id="weeklyCalendarHead"></thead>
                        <tbody id="weeklyCalendarBody"></tbody>
                    </table>
                </div>

                <!-- Seçilen Zaman Aralığı İçin Saat Bazlı Müsaitlik & Kişi Tahsisi -->
                <div class="assignment-workspace">
                    <div class="assignment-left">
                        <h3 id="selectedRangeTitle">Seçilen Aralık: 27 Kasım 2026 Cuma (12:00 - 17:00)</h3>
                        <p class="panel-desc">Her saat diliminde müsait olan kişilere tıklayarak göreve tahsis edin:</p>
                        <div id="hourlyAvailabilityList" class="hourly-list"></div>
                    </div>

                    <div class="assignment-right">
                        <h3>Görev Detayları ve Mail Özeti</h3>
                        <div class="form-group">
                            <label>Görev Başlığı</label>
                            <input type="text" id="taskTitleInput" class="form-control" placeholder="Örn: Stant Görevlendirmesi / SCA'26 Karşılama">
                        </div>
                        <div class="form-group">
                            <label>İlgili Birim</label>
                            <select id="taskDepartmentInput" class="form-control">
                                <option value="">Kulüp Geneli</option>
                                <option value="sosyal_medya">Sosyal Medya</option>
                                <option value="iletisim">İletişim</option>
                                <option value="sponsorluk">Sponsorluk</option>
                                <option value="proje">Proje</option>
                                <option value="etkinlik_egitim">Etkinlik ve Eğitim</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Görev Açıklaması</label>
                            <textarea id="taskDescInput" class="form-control" rows="3" placeholder="Görev yeri, yapılacak işler ve notlar..."></textarea>
                        </div>

                        <div class="mail-preview-box">
                            <h4>Tahsis Edilen Kişiler &amp; Gidecek Mail Saatleri</h4>
                            <div id="assignmentSummaryList" class="summary-list">
                                <p class="muted-text">Henüz kimse tahsis edilmedi. Soldaki saatlerden müsait üyelere tıklayın.</p>
                            </div>
                        </div>

                        <button type="button" id="createTaskBtn" class="btn btn-primary btn-block" style="margin-top:16px;">Görevi Oluştur ve Mailleri Gönder</button>
                    </div>
                </div>
            </div>

            <!-- Oluşturulan Görevler & Gönderilen Mailler -->
            <div class="panel-card" style="margin-top:24px;">
                <h2>Oluşturulan Görevler ve Gönderilen E-postalar</h2>
                <div id="createdTasksList" class="created-tasks-list"></div>
            </div>
        </section>

        <!-- 3. ETKİNLİK PAYLAŞIMI -->
        <section id="tab-events" class="tab-panel">
            <div class="two-col-layout">
                <div class="panel-card">
                    <h2 id="eventFormTitle">Yeni Etkinlik Paylaş</h2>
                    <form id="adminEventForm" enctype="multipart/form-data">
                        <input type="hidden" id="edit_event_id" value="">
                        <div class="form-group">
                            <label>Etkinlik Adı</label>
                            <input type="text" id="ev_name" class="form-control" placeholder="Örn: Siber Güvenlik Atölyesi" required>
                        </div>
                        <div class="form-group">
                            <label>Etkinlik Tarihi ve Saati</label>
                            <input type="datetime-local" id="ev_date" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Etkinlik Açıklaması</label>
                            <textarea id="ev_des" class="form-control" rows="4" placeholder="Etkinlik detayları, konum ve katılım bilgileri..." required></textarea>
                        </div>
                        <div class="form-group">
                            <label>Etkinlik Görseli (Yükle)</label>
                            <input type="file" id="ev_image" class="form-control" accept="image/*">
                        </div>
                        <div class="form-group">
                            <label>Veya Mevcut Görsel Dosya Adı (opsiyonel)</label>
                            <input type="text" id="ev_url" class="form-control" placeholder="ör. btk_ekip.jpg">
                        </div>
                        <div class="form-group">
                            <label>Etkinlik Sayfa / Başvuru Linki</label>
                            <input type="text" id="ev_page" class="form-control" placeholder="ör. /hackhathon/ veya https://...">
                        </div>
                        <div class="form-btn-row">
                            <button type="submit" class="btn btn-primary" id="saveEventBtn">Etkinliği Paylaş</button>
                            <button type="button" class="btn btn-outline" id="cancelEventEditBtn" style="display:none;">İptal</button>
                        </div>
                    </form>
                </div>

                <div class="panel-card">
                    <h2>Yayındaki Etkinlikler</h2>
                    <div id="adminEventsList" class="admin-events-list"></div>
                </div>
            </div>
        </section>

        <!-- 4. ÜYELER & ROLLER -->
        <?php endif; ?>
        <section id="tab-members" class="tab-panel <?php echo $isManager ? '' : 'active'; ?>">
            <div class="panel-card">
                <div class="panel-head-row">
                    <div>
                        <h2><?php echo $isManager ? 'Kulüp Üyeleri, Aktif Üyeler ve Rol Tanımlama' : 'Kulüp Üye Listesi'; ?></h2>
                        <p class="panel-desc">
                            <?php if ($isManager): ?>
                                Siteye kayıt olan herkes kulüp üyesi sayılır. Yöneticiler alt seviye üyeleri aktif yapabilir ve birimsiz üyelere birim atayabilir; değişiklikler üst yönetim yetkisindedir.
                            <?php else: ?>
                                Aktif üye olarak kulübümüzdeki tüm kayıtlı üyeleri, birimlerini ve rollerini görüntüleyebilirsiniz.
                            <?php endif; ?>
                        </p>
                    </div>
                    <?php if ($isManager): ?>
                        <button type="button" class="btn btn-primary btn-sm" id="toggleNewMemberFormBtn">+ Yeni Üye Ekle</button>
                    <?php endif; ?>
                </div>

                <?php if ($isManager): ?>
                <form id="newMemberForm" class="new-member-box" style="display:none;">
                    <div class="task-filters-row">
                        <div>
                            <label>İsim</label>
                            <input type="text" id="nm_name" class="form-control" required>
                        </div>
                        <div>
                            <label>Soyisim</label>
                            <input type="text" id="nm_surname" class="form-control" required>
                        </div>
                        <div>
                            <label>E-posta</label>
                            <input type="email" id="nm_email" class="form-control" required>
                        </div>
                        <div>
                            <label>Şifre</label>
                            <input type="text" id="nm_password" class="form-control" value="123456" required>
                        </div>
                    </div>
                    <div class="task-filters-row" style="margin-top:10px;">
                        <div>
                            <label>Birim</label>
                            <select id="nm_dept" class="form-control">
                                <option value="">Kulüp Geneli / Yok</option>
                                <option value="sosyal_medya">Sosyal Medya</option>
                                <option value="iletisim">İletişim</option>
                                <option value="sponsorluk">Sponsorluk</option>
                                <option value="proje">Proje</option>
                                <option value="etkinlik_egitim">Etkinlik ve Eğitim</option>
                            </select>
                        </div>
                        <div>
                            <label>Rol</label>
                            <select id="nm_role" class="form-control">
                                <option value="uye">Üye</option>
                                <option value="birim_yardimcisi">Birim Başkan Yardımcısı</option>
                                <option value="birim_baskani">Birim Başkanı</option>
                                <option value="baskan_yardimcisi">Kulüp Başkan Yardımcısı</option>
                                <option value="baskan">Kulüp Başkanı</option>
                            </select>
                        </div>
                        <div>
                            <label>Aktif Üye mi?</label>
                            <select id="nm_active" class="form-control">
                                <option value="1">Evet (Aktif Üye)</option>
                                <option value="0">Hayır (Standart Üye)</option>
                            </select>
                        </div>
                        <div style="display:flex; align-items:flex-end;">
                            <button type="submit" class="btn btn-primary btn-block">Üyeyi Kaydet</button>
                        </div>
                    </div>
                </form>
                <?php endif; ?>

                <div class="table-search-bar">
                    <input type="text" id="memberSearchInput" class="form-control" placeholder="Üye ara (ad, soyad, e-posta, birim veya rol)...">
                </div>

                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Ad Soyad</th>
                                <th>E-posta</th>
                                <th>Üyelik Durumu</th>
                                <th>Birim</th>
                                <th>Rol</th>
                                <?php if ($isManager): ?>
                                    <th>İşlem</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody id="membersTableBody"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <?php if ($isManager): ?>
        <!-- 5. DERS PROGRAMLARI -->
        <section id="tab-schedules" class="tab-panel">
            <div class="panel-card">
                <div class="panel-head-row">
                    <div>
                        <h2>Üye Ders Programı Yönetimi</h2>
                        <p class="panel-desc">Aktif üyeler için ders (dolu) saatlerini ekleyin veya düzenleyin. İşaretlenmeyen saatler görevlendirme takviminde <strong>Müsait</strong> olarak görünür.</p>
                    </div>
                    <div class="schedule-controls-row">
                        <select id="scheduleMemberSelect" class="form-control"></select>
                        <input type="text" id="adminCourseName" class="form-control" placeholder="Ders adı" value="Ders">
                    </div>
                </div>
                <div class="schedule-table-wrap">
                    <table class="schedule-table">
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
                        <tbody id="adminScheduleBody"></tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <script>
        window.CURRENT_USER_LEVEL = <?php echo (int)$userLevel; ?>;
        window.CURRENT_USER_ID = <?php echo (int)$user['id']; ?>;
    </script>
    <script src="assets/js/admin.js"></script>
</body>
</html>
