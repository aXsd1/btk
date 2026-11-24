document.addEventListener("DOMContentLoaded", () => {
    syncHeaderAuth();
    bindContactForm();
});

async function syncHeaderAuth() {
    const actionsEl = document.getElementById("header-auth-actions");
    if (!actionsEl) return;

    try {
        const res = await fetch("api/session_status.php");
        const data = await res.json();
        if (data.logged_in) {
            let html = `<a href="profile.php" class="btn btn-outline">Profilim</a>`;
            if (data.is_manager) {
                html += `<a href="admin.php" class="btn btn-primary">Yönetim Paneli</a>`;
            } else if (data.can_view_members) {
                html += `<a href="admin.php" class="btn btn-primary">Üye Listesi</a>`;
            }
            actionsEl.innerHTML = html;
        }
    } catch (e) {
        // Sessizce varsayılan butonları koru
    }
}

function bindContactForm() {
    const form = document.getElementById("contactForm");
    if (!form) return;

    form.addEventListener("submit", async (e) => {
        e.preventDefault();
        const btn = form.querySelector("button[type='submit']");
        const orig = btn.textContent;
        btn.disabled = true;
        btn.textContent = "GÖNDERİLİYOR...";

        try {
            const fd = new FormData();
            fd.append("full_name", document.getElementById("contact_name").value);
            fd.append("email", document.getElementById("contact_email").value);
            fd.append("message", document.getElementById("contact_message").value);

            const res = await fetch("api/contact_api.php", { method: "POST", body: fd });
            const data = await res.json();
            alert(data.message);
            if (data.status === "success") {
                form.reset();
            }
        } catch (err) {
            alert("Mesaj gönderilirken bağlantı hatası oluştu.");
        } finally {
            btn.disabled = false;
            btn.textContent = orig;
        }
    });
}
