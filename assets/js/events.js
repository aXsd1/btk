document.addEventListener("DOMContentLoaded", () => {
    fetchEvents();
});

async function fetchEvents() {
    try {
        const response = await fetch('api/get_events.php');
        const data = await response.json();
        
        if (data.status === 'success') {
            renderEvents(data.data);
        } else {
            console.error("Etkinlikler alınamadı:", data.message);
        }
    } catch (error) {
        console.error("Fetch error:", error);
    }
}

function renderEvents(events) {
    const grid = document.getElementById('dynamic-events-grid');
    if (!grid) return;
    grid.innerHTML = '';
    
    if (events.length === 0) {
        grid.innerHTML = `<p style="grid-column: 1 / -1; text-align: center; color: var(--text-muted);">Yaklaşan etkinlik bulunmuyor.</p>`;
        return;
    }

    // İlk etkinlik her zaman 'featured' (büyük) olacak
    const featured = events[0];
    let featuredUrl = featured.event_page && String(featured.event_page).trim() !== '' ? String(featured.event_page).trim() : '#';
    if (featuredUrl.startsWith('/')) featuredUrl = featuredUrl.substring(1);
    
    let imgHtml = '';
    if (featured.event_url && String(featured.event_url).trim() !== '') {
        imgHtml = `<img src="assets/img/${featured.event_url}" alt="${featured.event_name}" style="width: 100%; height: 250px; object-fit: cover; border-radius: 4px; margin-bottom: 20px;">`;
    }

    let html = `
        <!-- Highlighted Event -->
        <div class="event-card featured" style="position:relative; overflow:hidden; display:flex; flex-direction:column;">
            ${imgHtml}
            <span class="date-bubble">${featured.formatted_date}</span>
            <h3>${featured.event_name.toUpperCase()}</h3>
            <p style="flex-grow:1; margin-bottom: 20px;">${featured.event_des}</p>
            <a href="${featuredUrl}" class="btn btn-outline" style="align-self:flex-start; text-decoration:none;">Sayfayı Ziyaret Et</a>
        </div>
    `;
    
    // Geriye kalan 2 etkinlik 'small' (küçük) olacak
    if (events.length > 1) {
        html += `<div class="small-events">`;
        for (let i = 1; i < events.length; i++) {
            const small = events[i];
            let smallUrl = small.event_page && String(small.event_page).trim() !== '' ? String(small.event_page).trim() : '#';
            if (smallUrl.startsWith('/')) smallUrl = smallUrl.substring(1);
            html += `
                <div class="small-event-card" style="display:flex; flex-direction:column;">
                    <span class="date-bubble">${small.formatted_date}</span>
                    <h3>${small.event_name.toUpperCase()}</h3>
                    <p style="flex-grow:1; margin-bottom: 15px;">${small.event_des}</p>
                    <a href="${smallUrl}" class="btn btn-outline" style="align-self:flex-start; padding:6px 12px; font-size:14px; text-decoration:none;">Ziyaret Et</a>
                </div>
            `;
        }
        html += `</div>`;
    }
    
    grid.innerHTML = html;
}
