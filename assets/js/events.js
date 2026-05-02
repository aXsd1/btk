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
    const featuredUrl = featured.event_page && featured.event_page.trim() !== '' ? featured.event_page : '#';
    
    let html = `
        <!-- Highlighted Event -->
        <div class="event-card featured" onclick="window.location.href='${featuredUrl}'" style="cursor:pointer; position:relative; overflow:hidden;">
            <span class="date-bubble">${featured.formatted_date}</span>
            <h3>${featured.event_name.toUpperCase()}</h3>
            <p>${featured.event_des}</p>
        </div>
    `;
    
    // Geriye kalan 2 etkinlik 'small' (küçük) olacak
    if (events.length > 1) {
        html += `<div class="small-events">`;
        for (let i = 1; i < events.length; i++) {
            const small = events[i];
            const smallUrl = small.event_page && small.event_page.trim() !== '' ? small.event_page : '#';
            html += `
                <div class="small-event-card" onclick="window.location.href='${smallUrl}'" style="cursor:pointer;">
                    <span class="date-bubble">${small.formatted_date}</span>
                    <h3>${small.event_name.toUpperCase()}</h3>
                    <p>${small.event_des}</p>
                </div>
            `;
        }
        html += `</div>`;
    }
    
    grid.innerHTML = html;
}
