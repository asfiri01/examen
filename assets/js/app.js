'use strict';

const STATE = { currentTab: 'all', dashInterval: null, debounceTimer: null, events: [] };
const CATEGORY_COLORS = {
    tech: { bg: '#DBEAFE', text: '#1D4ED8', primary: '#2563EB' },
    design: { bg: '#EDE9FE', text: '#6D28D9', primary: '#7C3AED' },
    business: { bg: '#FEF3C7', text: '#B45309', primary: '#EA580C' },
    science: { bg: '#DCFCE7', text: '#15803D', primary: '#16A34A' },
};

function showSection(id, btn) {
    ['events', 'dashboard', 'create'].forEach(section => {
        const el = document.getElementById('sec-' + section);
        if (el) el.classList.toggle('hidden', section !== id);
    });
    document.querySelectorAll('.nav-link').forEach(link => link.classList.remove('active'));
    if (btn) btn.classList.add('active');
    if (id === 'events') loadEvents();
    if (id === 'dashboard') startDashboard();
}

async function loadEvents() {
    const keyword = document.getElementById('search-input')?.value || '';
    const category = (document.getElementById('filter-category') || document.getElementById('filter-cat'))?.value || '';
    const hasPlaces = document.getElementById('filter-places')?.value === '1';
    showSkeletons();
    try {
        const response = await fetch('api/events.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ keyword, category, has_places: hasPlaces, tab: STATE.currentTab })
        });
        if (!response.ok) throw new Error('HTTP ' + response.status);
        const payload = await response.json();
        if (!payload.success) throw new Error(payload.error || 'Erreur API');
        STATE.events = payload.data || [];
        renderEventCards(payload.data);
        updateHero();
    } catch (error) {
        console.error('[loadEvents]', error);
        showToast('Impossible de charger les evenements.', 'error');
        showGridError('Erreur de connexion au serveur.');
    }
}

async function registerToEvent(eventId, name, email) {
    setButtonLoading('btn-register', true, 'Inscription...');
    try {
        const response = await fetch('events/register.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ event_id: eventId, name, email })
        });
        const payload = await response.json();
        if (!payload.success) {
            showToast(payload.error || 'Erreur inscription.', 'error');
            return;
        }
        closeRegisterModal();
        showToast('Inscription reussie. Ticket envoye si SMTP est configure.', 'success');
        const places = document.getElementById('places-' + eventId);
        const bar = document.getElementById('bar-' + eventId);
        const btn = document.getElementById('btn-' + eventId);
        if (places) places.textContent = `${payload.registered_count} / ${payload.capacity}`;
        if (bar) bar.style.width = payload.capacity_pct + '%';
        if (payload.is_full && btn) {
            btn.disabled = true;
            btn.textContent = 'Complet';
            btn.classList.add('opacity-40', 'cursor-not-allowed');
        }
        if (payload.alert_sent) showToast('Alerte 80% envoyee a l organisateur.', 'info');
    } catch (error) {
        console.error('[registerToEvent]', error);
        showToast('Erreur reseau.', 'error');
    } finally {
        setButtonLoading('btn-register', false, "S'inscrire");
    }
}

function debounceSearch() {
    clearTimeout(STATE.debounceTimer);
    STATE.debounceTimer = setTimeout(loadEvents, 400);
}

function startDashboard() {
    if (STATE.dashInterval) clearInterval(STATE.dashInterval);
    fetchDashboardStats();
    STATE.dashInterval = setInterval(fetchDashboardStats, 30000);
}

async function fetchDashboardStats() {
    try {
        const response = await fetch('api/stats.php');
        if (!response.ok) throw new Error('HTTP ' + response.status);
        const data = await response.json();
        if (!data.success) throw new Error(data.error || 'Erreur API');
        animateCounter('kpi-total', data.summary.total_registered);
        animateCounter('kpi-new-24h', data.summary.new_last_24h);
        animateCounter('kpi-alertes', data.summary.alert_count);
        const taux = document.getElementById('kpi-taux');
        if (taux) taux.textContent = data.summary.avg_fill_pct + '%';
        renderTop3(data.top3 || []);
        const last = document.getElementById('last-update');
        if (last) last.textContent = 'Mis a jour a ' + new Date().toLocaleTimeString('fr-FR');
    } catch (error) {
        console.error('[fetchDashboardStats]', error);
        clearInterval(STATE.dashInterval);
        setTimeout(startDashboard, 10000);
        showToast('Erreur dashboard. Nouvelle tentative dans 10s.', 'error');
    }
}

function renderEventCards(events) {
    const grid = document.getElementById('events-grid');
    if (!grid) return;
    if (!events || events.length === 0) {
        grid.innerHTML = '<div class="col-span-3 text-center py-16"><p class="font-display font-bold text-slate-600">Aucun evenement trouve</p></div>';
        return;
    }
    grid.innerHTML = events.map(e => {
        const pct = parseInt(e.fill_percentage, 10) || 0;
        const isFull = parseInt(e.available_places, 10) <= 0;
        const colors = CATEGORY_COLORS[e.category] || CATEGORY_COLORS.tech;
        const barColor = isFull ? '#DC2626' : pct >= 80 ? '#F59E0B' : colors.primary;
        return `<div class="event-card bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col shadow-sm" data-event-id="${e.id}">
            <div class="h-2" style="background:${colors.primary}"></div>
            <div class="p-5 flex flex-col flex-1">
                <span class="badge" style="background:${colors.bg};color:${colors.text}">${e.category}</span>
                <h3 class="font-display font-bold text-base text-slate-900 my-2">${escapeHtml(e.title)}</h3>
                <p class="text-xs text-slate-500">${formatDate(e.event_date)}</p>
                <p class="text-xs text-slate-500 mb-3">${escapeHtml(e.location)}</p>
                <p class="text-xs text-slate-600 flex-1">${escapeHtml(e.description)}</p>
                <div class="mt-4">
                    <div class="flex justify-between text-xs font-display font-bold mb-1">
                        <span>Capacite</span><span id="places-${e.id}" style="color:${barColor}">${e.registered_count} / ${e.capacity}</span>
                    </div>
                    <div class="cap-bar"><div class="cap-bar-fill" id="bar-${e.id}" style="width:${pct}%;background:${barColor}"></div></div>
                </div>
                <button id="btn-${e.id}" ${isFull ? 'disabled' : `onclick="openReg(${e.id})"`}
                    class="mt-4 w-full py-2.5 rounded-xl font-display font-bold text-xs text-white ${isFull ? 'opacity-40 cursor-not-allowed' : ''}"
                    style="background:${isFull ? '#94A3B8' : colors.primary}">${isFull ? 'Complet' : "S'inscrire"}</button>
            </div>
        </div>`;
    }).join('');
}

function renderTop3(top3) {
    const list = document.getElementById('top-list');
    if (!list) return;
    list.innerHTML = top3.map((event, index) => `
        <div class="flex items-center gap-4 p-3 rounded-xl bg-slate-50">
            <span class="font-display font-black text-2xl text-slate-200">0${index + 1}</span>
            <div class="flex-1"><p class="font-display font-bold text-sm text-slate-900 mb-1">${escapeHtml(event.title)}</p>
            <div class="cap-bar"><div class="cap-bar-fill" style="width:${event.fill_pct}%;background:#2563eb"></div></div></div>
            <span class="badge" style="background:#dbeafe;color:#1d4ed8">${event.fill_pct}%</span>
        </div>`).join('');
}

function filterTab(tab, el) {
    STATE.currentTab = tab;
    if (typeof currentTab !== 'undefined') currentTab = tab;
    document.querySelectorAll('.tab-btn').forEach(button => button.classList.remove('active'));
    if (el) el.classList.add('active');
    loadEvents();
}

function openReg(id) {
    const event = STATE.events.find(item => Number(item.id) === Number(id));
    if (!event) return;
    window.selected = event;
    document.getElementById('m-title').textContent = event.title;
    document.getElementById('m-info').textContent = `${formatDate(event.event_date)} - ${event.location}`;
    document.getElementById('m-places').textContent = `${event.available_places} place(s) restante(s)`;
    document.getElementById('m-bar').style.width = `${event.fill_percentage}%`;
    document.getElementById('modal-reg').classList.remove('hidden');
}

function closeReg() {
    document.getElementById('modal-reg')?.classList.add('hidden');
    window.selected = null;
}

function closeRegisterModal() {
    closeReg();
}

async function submitReg() {
    const event = window.selected;
    const name = document.getElementById('r-name')?.value.trim() || '';
    const email = document.getElementById('r-email')?.value.trim() || '';
    if (!event || !name || !email) {
        showToast('Remplissez tous les champs.', 'error');
        return;
    }
    await registerToEvent(Number(event.id), name, email);
}

async function submitCreate() {
    const payload = {
        title: document.getElementById('f-title')?.value.trim() || '',
        description: document.getElementById('f-desc')?.value.trim() || '',
        date: document.getElementById('f-date')?.value || '',
        location: document.getElementById('f-lieu')?.value.trim() || '',
        capacity: document.getElementById('f-cap')?.value || '',
        category: document.getElementById('f-cat')?.value || 'tech',
        organizer_email: document.getElementById('f-email')?.value.trim() || '',
    };
    if (!payload.title || !payload.description || !payload.date || !payload.location || !payload.capacity || !payload.organizer_email) {
        showToast('Remplissez tous les champs obligatoires.', 'error');
        return;
    }

    setLoad('btn-create', 'lbl-create', 'spn-create', true, 'Creation...');
    try {
        const response = await fetch('events/create.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await response.json();
        if (!data.success) throw new Error(data.error || 'Erreur creation');
        showToast('Evenement cree avec succes.', 'success');
        ['f-title', 'f-desc', 'f-date', 'f-lieu', 'f-cap', 'f-email'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });
        loadEvents();
    } catch (error) {
        console.error('[submitCreate]', error);
        showToast(error.message || 'Creation impossible.', 'error');
    } finally {
        setLoad('btn-create', 'lbl-create', 'spn-create', false, "Creer l'evenement");
    }
}

function startDash() {
    startDashboard();
}

function updateHero() {
    animateCounter('h-total', STATE.events.length);
    animateCounter('h-inscrits', STATE.events.reduce((sum, event) => sum + Number(event.registered_count || 0), 0));
    animateCounter('h-complets', STATE.events.filter(event => Number(event.available_places) <= 0).length);
    const new24 = document.getElementById('h-new24');
    if (new24) new24.textContent = '-';
}

function openLogin() {
    document.getElementById('modal-login')?.classList.remove('hidden');
}

function fakeLogin() {
    document.getElementById('modal-login')?.classList.add('hidden');
    showToast('Connecte en tant qu organisateur.', 'success');
}

function showSkeletons(count = 3) {
    const grid = document.getElementById('events-grid');
    if (!grid) return;
    grid.innerHTML = Array.from({ length: count }, () => '<div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm"><div class="skeleton h-5 w-3/4 mb-2"></div><div class="skeleton h-3 w-full mb-2"></div><div class="skeleton h-9 w-28 rounded-xl"></div></div>').join('');
}

function showGridError(message) {
    const grid = document.getElementById('events-grid');
    if (grid) grid.innerHTML = `<div class="col-span-3 text-center py-16"><p class="font-display font-bold text-red-600">${escapeHtml(message)}</p></div>`;
}

function showToast(message, type = 'info') {
    const container = document.getElementById('toast-container');
    if (!container) return;
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(() => toast.remove(), 3500);
}

function setButtonLoading(buttonId, loading, loadingText = 'Chargement...') {
    const btn = document.getElementById(buttonId);
    if (!btn) return;
    btn.disabled = loading;
    if (loading) {
        btn.dataset.originalText = btn.textContent;
        btn.textContent = loadingText;
    } else {
        btn.textContent = btn.dataset.originalText || loadingText;
    }
}

function setLoad(btnId, labelId, spinnerId, loading, text) {
    const btn = document.getElementById(btnId);
    const label = document.getElementById(labelId);
    const spinner = document.getElementById(spinnerId);
    if (btn) btn.disabled = loading;
    if (spinner) spinner.classList.toggle('hidden', !loading);
    if (label && text) label.textContent = text;
}

function animateCounter(elementId, target) {
    const el = document.getElementById(elementId);
    if (el) el.textContent = target;
}

function formatDate(dateStr) {
    if (!dateStr) return '-';
    return new Date(dateStr.replace(' ', 'T')).toLocaleDateString('fr-FR', {
        weekday: 'short', day: 'numeric', month: 'short', year: 'numeric',
        hour: '2-digit', minute: '2-digit'
    });
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
}

document.addEventListener('DOMContentLoaded', () => {
    loadEvents();
    document.getElementById('modal-reg')?.addEventListener('click', event => {
        if (event.target === event.currentTarget) closeReg();
    });
    document.getElementById('modal-login')?.addEventListener('click', event => {
        if (event.target === event.currentTarget) event.currentTarget.classList.add('hidden');
    });
});
