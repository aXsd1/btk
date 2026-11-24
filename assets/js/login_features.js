function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    toast.innerText = message;
    toast.style.position = 'fixed';
    toast.style.top = '20px';
    toast.style.left = '50%';
    toast.style.transform = 'translateX(-50%)';
    toast.style.padding = '15px 25px';
    toast.style.borderRadius = '5px';
    toast.style.color = '#fff';
    toast.style.fontWeight = 'bold';
    toast.style.zIndex = '9999';
    toast.style.boxShadow = '0 4px 6px rgba(0,0,0,0.1)';
    toast.style.transition = 'opacity 0.3s, top 0.3s';
    toast.style.opacity = '0';
    toast.style.backgroundColor = type === 'success' ? '#28a745' : '#dc3545';

    document.body.appendChild(toast);

    setTimeout(() => { toast.style.opacity = '1'; }, 10);
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.top = '0px';
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

document.addEventListener("DOMContentLoaded", () => {
    const currentPath = window.location.pathname;

    // Login Form Logic
    if (currentPath.includes("login.html")) {
        const loginForm = document.querySelector("form");
        if (loginForm) {
            loginForm.addEventListener("submit", async (e) => {
                e.preventDefault();
                
                const email = document.getElementById("email").value;
                const password = document.getElementById("password").value;
                const submitBtn = loginForm.querySelector("button[type='submit']");
                
                submitBtn.disabled = true;
                const originalText = submitBtn.innerText;
                submitBtn.innerText = "Giriş Yapılıyor...";

                try {
                    const formData = new FormData();
                    formData.append("email", email);
                    formData.append("password", password);

                    const response = await fetch("api/login_acc.php", {
                        method: "POST",
                        body: formData
                    });

                    const data = await response.json();

                    if (data.status === "success") {
                        showToast(data.message, 'success');
                        setTimeout(() => { window.location.href = "profile.php"; }, 1500); // Profil sayfasına yönlendir
                    } else {
                        showToast(data.message, 'error');
                        submitBtn.disabled = false;
                        submitBtn.innerText = originalText;
                    }
                } catch (error) {
                    console.error("Login error:", error);
                    showToast("Bir hata oluştu, lütfen tekrar deneyin.", 'error');
                    submitBtn.disabled = false;
                    submitBtn.innerText = originalText;
                }
            });
        }
    }

    // Register Form Logic
    if (currentPath.includes("register.html")) {
        const registerForm = document.querySelector("form");
        if (registerForm) {
            registerForm.addEventListener("submit", async (e) => {
                e.preventDefault();
                
                const name = document.getElementById("name").value;
                const surname = document.getElementById("surname").value;
                const email = document.getElementById("email").value;
                const password = document.getElementById("password").value;
                const submitBtn = registerForm.querySelector("button[type='submit']");
                
                submitBtn.disabled = true;
                const originalText = submitBtn.innerText;
                submitBtn.innerText = "Kayıt Olunuyor...";

                try {
                    const formData = new FormData();
                    formData.append("name", name);
                    formData.append("surname", surname);
                    formData.append("email", email);
                    formData.append("password", password);

                    const response = await fetch("api/create_acc.php", {
                        method: "POST",
                        body: formData
                    });

                    const data = await response.json();
                    
                    if (data.status === "success") {
                        showToast(data.message, 'success');
                        setTimeout(() => { window.location.href = "profile.php"; }, 1500); // Başarılı kayıttan sonra profile atar
                    } else {
                        showToast(data.message, 'error');
                        submitBtn.disabled = false;
                        submitBtn.innerText = originalText;
                    }
                } catch (error) {
                    console.error("Register error:", error);
                    showToast("Bir hata oluştu, lütfen tekrar deneyin.", 'error');
                    submitBtn.disabled = false;
                    submitBtn.innerText = originalText;
                }
            });
        }
    }
});
