let showingAllEvents = false;

document.addEventListener("DOMContentLoaded", () => {
    fetchEvents(false);

    const toggleBtn = document.getElementById('toggle-all-events-btn');
    if (toggleBtn) {
        toggleBtn.addEventListener('click', () => {
            showingAllEvents = !showingAllEvents;
            fetchEvents(showingAllEvents);
            toggleBtn.textContent = showingAllEvents ? 'ÖNE ÇIKANLARI GÖSTER' : 'TÜMÜNÜ GÖR';
        });
    }
});

async function fetchEvents(showAll = false) {
    try {
        const url = showAll ? 'api/get_events.php?all=1' : 'api/get_events.php';
        const response = await fetch(url);
        const data = await response.json();

        if (data.status === 'success') {
            renderEvents(data.data, showAll);
        } else {
            console.error("Etkinlikler alınamadı:", data.message);
        }
    } catch (error) {
        console.error("Fetch error:", error);
    }
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text ?? '';
    return div.innerHTML;
}

function normalizeEventUrl(raw) {
    if (!raw || String(raw).trim() === '') return '#';
    let url = String(raw).trim();
    if (url.startsWith('http://') || url.startsWith('https://')) return url;
    if (url.startsWith('/')) return url.substring(1);
    return url;
}

function renderEvents(events, showAll) {
    const grid = document.getElementById('dynamic-events-grid');
    if (!grid) return;
    grid.innerHTML = '';

    if (events.length === 0) {
        grid.innerHTML = `<p style="grid-column: 1 / -1; text-align: center; color: var(--color-text-light);">Henüz paylaşılmış etkinlik bulunmuyor.</p>`;
        return;
    }

    if (showAll) {
        grid.classList.add('events-grid-all');
        let html = '';
        events.forEach(ev => {
            const evUrl = normalizeEventUrl(ev.event_page);
            const hasImg = ev.event_url && String(ev.event_url).trim() !== '' && String(ev.event_url).trim() !== '0';
            const imgHtml = hasImg
                ? `<img src="assets/img/${escapeHtml(ev.event_url)}" alt="${escapeHtml(ev.event_name)}" class="event-thumb">`
                : `<div class="event-thumb-placeholder">KBÜ BTK</div>`;
            const targetAttr = evUrl.startsWith('http') ? 'target="_blank" rel="noopener"' : '';
            html += `
                <div class="event-card">
                    ${imgHtml}
                    <span class="date-bubble">${escapeHtml(ev.formatted_date)}</span>
                    <h3>${escapeHtml(ev.event_name)}</h3>
                    <p>${escapeHtml(ev.event_des)}</p>
                    <a href="${escapeHtml(evUrl)}" ${targetAttr} class="btn btn-outline" style="margin-top:16px; align-self:flex-start;">Detayları Gör</a>
                </div>
            `;
        });
        grid.innerHTML = html;
        return;
    }

    grid.classList.remove('events-grid-all');
    const featured = events[0];
    const featuredUrl = normalizeEventUrl(featured.event_page);
    const featuredTarget = featuredUrl.startsWith('http') ? 'target="_blank" rel="noopener"' : '';
    const hasFeaturedImg = featured.event_url && String(featured.event_url).trim() !== '' && String(featured.event_url).trim() !== '0';
    const imgHtml = hasFeaturedImg
        ? `<img src="assets/img/${escapeHtml(featured.event_url)}" alt="${escapeHtml(featured.event_name)}" style="width: 100%; height: 240px; object-fit: cover; border-radius: 12px; margin-bottom: 20px;">`
        : '';

    let html = `
        <div class="event-card featured">
            ${imgHtml}
            <span class="date-bubble">${escapeHtml(featured.formatted_date)}</span>
            <h3>${escapeHtml(featured.event_name)}</h3>
            <p style="flex-grow:1; margin-bottom: 20px;">${escapeHtml(featured.event_des)}</p>
            <a href="${escapeHtml(featuredUrl)}" ${featuredTarget} class="btn btn-outline" style="align-self:flex-start;">Sayfayı Ziyaret Et</a>
        </div>
    `;

    if (events.length > 1) {
        html += `<div class="small-events">`;
        for (let i = 1; i < events.length; i++) {
            const small = events[i];
            const smallUrl = normalizeEventUrl(small.event_page);
            const smallTarget = smallUrl.startsWith('http') ? 'target="_blank" rel="noopener"' : '';
            html += `
                <div class="small-event-card" style="display:flex; flex-direction:column;">
                    <span class="date-bubble">${escapeHtml(small.formatted_date)}</span>
                    <h3>${escapeHtml(small.event_name)}</h3>
                    <p style="flex-grow:1; margin-bottom: 15px;">${escapeHtml(small.event_des)}</p>
                    <a href="${escapeHtml(smallUrl)}" ${smallTarget} class="btn btn-outline" style="align-self:flex-start; padding:8px 16px; font-size:13px;">Ziyaret Et</a>
                </div>
            `;
        }
        html += `</div>`;
    }

    grid.innerHTML = html;
}
