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

let currentProjectId = null;
let isLoggedIn = false;

document.addEventListener("DOMContentLoaded", () => {
    fetchProjects();
});

async function fetchProjects() {
    try {
        const response = await fetch('../api/get_projects.php');
        const data = await response.json();
        
        if (data.status === 'success') {
            isLoggedIn = data.is_logged_in;
            renderProjects(data.data);
        } else {
            console.error("Projeler alınamadı:", data.message);
        }
    } catch (error) {
        console.error("Fetch error:", error);
    }
}

function renderProjects(projects) {
    const grid = document.querySelector('.project-grid');
    grid.innerHTML = ''; // Clear static content
    
    if (projects.length === 0) {
        grid.innerHTML = `<p style="color: var(--cyber-blue); font-size: 18px; text-align: center; width: 100%;">Henüz proje bulunmuyor.</p>`;
        return;
    }

    projects.forEach(p => {
        const card = document.createElement('div');
        card.className = 'card';
        card.onclick = () => openModal(p.id, p.project_name, p.team, p.project_des, p.github, p.video_url, p.project_url, p.team_member_names, p.has_voted);
        
        let imgHtml = '';
        if (p.project_url && p.project_url.trim() !== '') {
            imgHtml = `<img src="../assets/img/${p.project_url}" alt="${p.project_name}" style="width: 100%; height: 180px; object-fit: cover; border-radius: 4px; margin-bottom: 20px; border: 1px solid var(--cyber-blue-dim);">`;
        }

        card.innerHTML = `
            <div class="card-header">
                <div class="project-name">${p.project_name.toUpperCase()}</div>
                <div class="team-name">TAKIM: ${p.team}</div>
            </div>
            ${imgHtml}
            <p class="project-desc">${p.project_des}</p>
            <button class="btn-cyber">Detayları Gör</button>
        `;
        grid.appendChild(card);
    });
}

const modal = document.getElementById('projectModal');
const mTitle = document.getElementById('m-title');
const mTeam = document.getElementById('m-team');
const mDesc = document.getElementById('m-desc');
const mVideoContainer = document.getElementById('m-video-container');
const mLinks = document.getElementById('m-links');
const mTeamMembersList = document.getElementById('m-team-members-list');
const mTeamMembersBox = document.getElementById('m-team-members-box');

function openModal(id, title, team, desc, github, video_url, project_url, team_members_names, has_voted) {
    currentProjectId = id;
    mTitle.innerText = title.toUpperCase();
    mTeam.innerText = 'TAKIM: ' + team.toUpperCase();
    mDesc.innerText = desc;

    // Team Members
    mTeamMembersList.innerHTML = '';
    if (team_members_names && team_members_names.trim() !== '') {
        const members = team_members_names.split('|');
        members.forEach(member => {
            if (member.trim() !== '') {
                mTeamMembersList.innerHTML += `<li>${member.trim()}</li>`;
            }
        });
        mTeamMembersBox.style.display = 'block';
    } else {
        mTeamMembersList.innerHTML = `<li><span style="color:var(--text-muted);">Belirtilmemiş</span></li>`;
        mTeamMembersBox.style.display = 'block';
    }

    // Video/Demo HTML
    if (video_url && video_url.trim() !== '') {
        let embedHtml = `<a href="${video_url}" target="_blank" class="btn-cyber" style="text-decoration:none;">Video / Demo'yu İzle</a>`;
        
        if (video_url.includes("youtube.com/watch") || video_url.includes("youtu.be/")) {
            let videoId = "";
            if (video_url.includes("v=")) {
                videoId = video_url.split('v=')[1].split('&')[0];
            } else if (video_url.includes("youtu.be/")) {
                videoId = video_url.split('youtu.be/')[1].split('?')[0];
            }
            if (videoId) {
                embedHtml = `<iframe width="100%" height="100%" src="https://www.youtube.com/embed/${videoId}" frameborder="0" allowfullscreen style="border-radius: 4px;"></iframe>`;
            }
        }
        
        mVideoContainer.innerHTML = embedHtml;
    } else {
        mVideoContainer.innerHTML = `<span style="color:var(--text-muted);">Prototip videosu bulunmuyor.</span>`;
    }

    // Sidebar Links
    mLinks.innerHTML = '';
    
    if (github && github.trim() !== '') {
        mLinks.innerHTML += `<a href="${github}" target="_blank" class="btn-cyber" style="width: 100%; text-decoration:none; margin-bottom: 15px; display:block;">GitHub Reposu</a>`;
    }

    if (mLinks.innerHTML === '') {
        mLinks.innerHTML = `<span style="color:var(--text-muted);">Bağlantı eklenmemiş.</span>`;
    }

    const rateBtn = document.getElementById('rate-btn');
    if (!isLoggedIn) {
        rateBtn.innerText = "Puan vermek için giriş yap";
        rateBtn.onclick = () => { window.location.href = '../login.html'; };
        rateBtn.style.opacity = "0.7";
        rateBtn.style.cursor = "pointer";
    } else if (has_voted) {
        rateBtn.innerText = "Zaten oy verdiniz";
        rateBtn.onclick = null;
        rateBtn.style.opacity = "0.5";
        rateBtn.style.cursor = "not-allowed";
    } else {
        rateBtn.innerText = "Projeyi Puanla";
        rateBtn.onclick = openRatingModal;
        rateBtn.style.opacity = "1";
        rateBtn.style.cursor = "pointer";
    }

    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeModal() {
    modal.classList.remove('active');
    document.body.style.overflow = 'auto';
}

modal.addEventListener('click', function(e) {
    if (e.target === modal) {
        closeModal();
    }
});

const ratingModal = document.getElementById('ratingModal');
function openRatingModal() {
    ratingModal.classList.add('active');
}

function closeRatingModal() {
    ratingModal.classList.remove('active');
    document.querySelectorAll('.star').forEach(s => s.classList.remove('active', 'hover'));
    if(document.getElementById('r_one')) document.getElementById('r_one').value = '';
    if(document.getElementById('r_two')) document.getElementById('r_two').value = '';
    if(document.getElementById('r_three')) document.getElementById('r_three').value = '';
    if(document.getElementById('r_four')) document.getElementById('r_four').value = '';
}

if (ratingModal) {
    document.querySelectorAll('.star-rating').forEach(container => {
        const stars = container.querySelectorAll('.star');
        const targetId = container.getAttribute('data-target');
        const hiddenInput = document.getElementById(targetId);

        stars.forEach(star => {
            star.addEventListener('mouseover', function() {
                const val = parseInt(this.getAttribute('data-val'));
                stars.forEach(s => {
                    if (parseInt(s.getAttribute('data-val')) <= val) {
                        s.classList.add('hover');
                    } else {
                        s.classList.remove('hover');
                    }
                });
            });

            star.addEventListener('mouseout', function() {
                stars.forEach(s => s.classList.remove('hover'));
            });

            star.addEventListener('click', function() {
                const val = parseInt(this.getAttribute('data-val'));
                hiddenInput.value = val;
                stars.forEach(s => {
                    if (parseInt(s.getAttribute('data-val')) <= val) {
                        s.classList.add('active');
                    } else {
                        s.classList.remove('active');
                    }
                });
            });
        });
    });

    ratingModal.addEventListener('click', function(e) {
        if (e.target === ratingModal) {
            closeRatingModal();
        }
    });

    const ratingForm = document.getElementById('ratingForm');
    ratingForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!currentProjectId) return;
        
        const formData = new FormData();
        formData.append('project_id', currentProjectId);
        formData.append('puan_one', document.getElementById('r_one').value);
        formData.append('puan_two', document.getElementById('r_two').value);
        formData.append('puan_three', document.getElementById('r_three').value);
        formData.append('puan_four', document.getElementById('r_four').value);

        try {
            const response = await fetch('../api/submit_rating.php', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();
            if (data.status === 'success') {
                showToast('Puanlar başarıyla kaydedildi!', 'success');
                closeRatingModal();
                const rateBtn = document.getElementById('rate-btn');
                if (rateBtn) {
                    rateBtn.innerText = "Zaten oy verdiniz";
                    rateBtn.onclick = null;
                    rateBtn.style.opacity = "0.5";
                    rateBtn.style.cursor = "not-allowed";
                }
                fetchProjects();
            } else {
                showToast('Hata: ' + data.message, 'error');
            }
        } catch (error) {
            console.error("Rating error:", error);
            showToast('Puan gönderilirken bir hata oluştu.', 'error');
        }
    });
}