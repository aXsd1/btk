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
                        alert(data.message);
                        window.location.href = "profile.php"; // Profil sayfasına yönlendir
                    } else {
                        alert(data.message);
                        submitBtn.disabled = false;
                        submitBtn.innerText = originalText;
                    }
                } catch (error) {
                    console.error("Login error:", error);
                    alert("Bir hata oluştu, lütfen tekrar deneyin.");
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
                        alert(data.message);
                        window.location.href = "profile.php"; // Başarılı kayıttan sonra profile atar
                    } else {
                        alert(data.message);
                        submitBtn.disabled = false;
                        submitBtn.innerText = originalText;
                    }
                } catch (error) {
                    console.error("Register error:", error);
                    alert("Bir hata oluştu, lütfen tekrar deneyin.");
                    submitBtn.disabled = false;
                    submitBtn.innerText = originalText;
                }
            });
        }
    }
});
