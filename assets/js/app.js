/**
 * EventHub Pro — assets/js/app.js
 * JavaScript principal — Fetch API (Parties 4.1 et 4.2)
 */

'use strict';

const STATE = {
    currentTab:    'all',
    dashInterval:  null,
    debounceTimer: null,
    selectedEvent: null,
    prevFillPct:   {},   // mémoriser les taux pour détecter les passages à 100%
};

const CATEGORY_COLORS = {
    tech:     { bg: '#DBEAFE', text: '#1D4ED8', primary: '#2563EB' },
    design:   { bg: '#EDE9FE', text: '#6D28D9', primary: '#7C3AED' },
    business: { bg: '#FEF3C7', text: '#B45309', primary: '#EA580C' },
    science:  { bg: '#DCFCE7', text: '#15803D', primary: '#16A34A' },
};


// ══════════════════════════════════════════════════════════════════════════
// PARTIE 4.1 — CHARGEMENT DES ÉVÉNEMENTS
// ══════════════════════════════════════════════════════════════════════════

async function loadEvents() {
    const keyword   = document.getElementById('search-input')?.value ?? '';
    const category  = document.getElementById('filter-category')?.value ?? '';
    const hasPlaces = document.getElementById('filter-places')?.value === '1';

    showSkeletons();

    try {
        const response = await fetch('api/events.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify({
                keyword,
                category,
                has_places: hasPlaces,
                tab:        STATE.currentTab,
            }),
        });

        if (!response.ok) throw new Error('HTTP ' + response.status);

        const data = await response.json();

        if (data.success) {
            renderEventCards(data.data);
            renderPagination(data.meta);
        } else {
            showGridError(data.error ?? 'Erreur inconnue.');
        }

    } catch (err) {
        console.error('[loadEvents]', err);
        showToast('Impossible de charger les événements.', 'error');
        showGridError('Erreur de connexion au serveur.');
    }
}


// ══════════════════════════════════════════════════════════════════════════
// PARTIE 4.1 — INSCRIPTION EN TEMPS RÉEL
// ══════════════════════════════════════════════════════════════════════════

async function registerToEvent(eventId, name, email) {
    setButtonLoading('btn-register', true, 'Inscription en cours…');

    try {
        const response = await fetch('events/register.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify({ event_id: eventId, name, email }),
        });

        const data = await response.json();

        if (data.success) {
            closeRegisterModal();
            showToast('Inscription réussie ! Ticket envoyé par email.', 'success');

            // Mise à jour de la barre de capacité SANS rechargement (Partie 4.1)
            const bar    = document.getElementById('bar-'    + eventId);
            const places = document.getElementById('places-' + eventId);
            const btn    = document.getElementById('btn-'    + eventId);
            if (bar)    bar.style.width         = data.capacity_pct + '%';
            if (places) places.textContent      = ''; // rechargé par loadEvents si besoin

            if (data.is_full && btn) {
                btn.disabled     = true;
                btn.textContent  = 'Complet';
                btn.style.background = '#94A3B8';
                btn.onclick      = null;
            }

            if (data.alert_sent) {
                showToast('Alerte 80% envoyée à l\'organisateur.', 'info');
            }

        } else {
            showToast(data.error ?? 'Erreur lors de l\'inscription.', 'error');
        }

    } catch (err) {
        console.error('[registerToEvent]', err);
        showToast('Erreur réseau. Veuillez réessayer.', 'error');
    } finally {
        setButtonLoading('btn-register', false, "S'inscrire");
    }
}


// ══════════════════════════════════════════════════════════════════════════
// PARTIE 4.1 — RECHERCHE AVEC DEBOUNCE (400ms)
// ══════════════════════════════════════════════════════════════════════════

function debounceSearch() {
    clearTimeout(STATE.debounceTimer);
    STATE.debounceTimer = setTimeout(loadEvents, 400);
}


// ══════════════════════════════════════════════════════════════════════════
// PARTIE 4.2 — DASHBOARD TEMPS RÉEL
// ══════════════════════════════════════════════════════════════════════════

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
        if (!data.success) throw new Error(data.error);

        // Mettre à jour les KPI avec animation
        animateCounter('kpi-total',   data.summary.total_registered);
        animateCounter('kpi-new-24h', data.summary.new_last_24h);
        animateCounter('kpi-alertes', data.summary.alert_count);
        const tauxEl = document.getElementById('kpi-taux');
        if (tauxEl) tauxEl.textContent = (data.summary.avg_fill_pct ?? 0) + '%';

        // Mise à jour du Top 3
        renderTop3(data.top3);

        // Notification toast si un événement passe à 100% (Partie 4.2)
        if (data.per_event) {
            data.per_event.forEach(ev => {
                const prev = STATE.prevFillPct[ev.id] ?? 0;
                if (prev < 100 && parseInt(ev.fill_pct) >= 100) {
                    showToast('🎉 L\'événement "' + ev.title + '" est maintenant COMPLET !', 'info');
                }
                STATE.prevFillPct[ev.id] = parseInt(ev.fill_pct);
            });
        }

        // Horodatage
        const lastUpdate = document.getElementById('last-update');
        if (lastUpdate) lastUpdate.textContent = 'Mis à jour à ' + new Date().toLocaleTimeString('fr-FR');

    } catch (err) {
        console.error('[fetchDashboardStats]', err);
        // Réessayer dans 10s si erreur (Partie 4.2)
        clearInterval(STATE.dashInterval);
        setTimeout(startDashboard, 10000);
        showToast('Erreur dashboard. Nouvelle tentative dans 10s.', 'error');
    }
}

/** Affiche le top 3 des événements les plus remplis */
function renderTop3(top3) {
    const el = document.getElementById('top3-list');
    if (!el || !top3) return;
    el.innerHTML = top3.map((ev, i) => `
        <div class="flex items-center gap-3 p-3 bg-white rounded-xl border border-slate-200">
            <span class="font-display font-bold text-2xl text-slate-300">${i + 1}</span>
            <div class="flex-1 min-w-0">
                <p class="font-display font-bold text-sm text-slate-900 truncate">${ev.title}</p>
                <div class="h-1.5 bg-slate-100 rounded-full mt-1">
                    <div class="h-full rounded-full transition-all duration-700"
                         style="width:${ev.fill_pct}%;background:#2563EB"></div>
                </div>
            </div>
            <span class="text-xs font-bold text-blue-600">${ev.fill_pct}%</span>
        </div>`).join('');
}

/** Affiche la pagination si nécessaire */
function renderPagination(meta) {
    const el = document.getElementById('pagination');
    if (!el || !meta || meta.pages <= 1) {
        if (el) el.innerHTML = '';
        return;
    }
    let html = '<div class="flex gap-2 justify-center mt-6">';
    for (let p = 1; p <= meta.pages; p++) {
        const active = p === meta.page;
        html += `<button onclick="loadPage(${p})"
                         class="px-3 py-1.5 rounded-lg text-sm font-bold ${active ? 'bg-blue-600 text-white' : 'bg-white border border-slate-200 text-slate-600'}">${p}</button>`;
    }
    html += '</div>';
    el.innerHTML = html;
}

// ══════════════════════════════════════════════════════════════════════════
// POINT CRÉATIF AJAX — Désinscription en temps réel (Bonus 4.1)
// Fonctionnalité : le participant peut annuler son inscription depuis
// l'interface en fournissant son token. La place est libérée et la carte
// mise à jour en temps réel sans rechargement de page.
// ══════════════════════════════════════════════════════════════════════════

async function unregisterFromEvent(token) {
    if (!confirm('Êtes-vous sûr(e) de vouloir vous désinscrire ?')) return;

    try {
        const response = await fetch('events/unregister.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify({ token }),
        });
        const data = await response.json();

        if (data.success) {
            showToast('Désinscription effectuée.', 'success');
            loadEvents(); // Recharger les cartes pour refléter la place libérée
        } else {
            showToast(data.error ?? 'Erreur lors de la désinscription.', 'error');
        }
    } catch (err) {
        console.error('[unregisterFromEvent]', err);
        showToast('Erreur réseau.', 'error');
    }
}


// ══════════════════════════════════════════════════════════════════════════
// FOURNI — RENDU DES CARTES (inchangé)
// ══════════════════════════════════════════════════════════════════════════

function renderEventCards(events) {
    const grid = document.getElementById('events-grid');
    if (!events || events.length === 0) {
        grid.innerHTML = `
            <div class="col-span-3 text-center py-16">
                <div class="text-5xl mb-4">🔍</div>
                <p class="font-display font-bold text-slate-600 text-lg">Aucun événement trouvé</p>
                <p class="text-slate-400 text-sm mt-2">Modifiez vos critères de recherche</p>
            </div>`;
        return;
    }

    grid.innerHTML = events.map(e => {
        const pct      = parseInt(e.fill_percentage) || 0;
        const isFull   = e.available_places <= 0;
        const isWarn   = pct >= 80 && !isFull;
        const colors   = CATEGORY_COLORS[e.category] || { bg: '#F1F5F9', text: '#334155', primary: '#64748B' };
        const barColor = isFull ? '#DC2626' : isWarn ? '#F59E0B' : colors.primary;

        return `
        <div class="event-card bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col shadow-sm"
             data-event-id="${e.id}">
            <div class="h-2" style="background:${colors.primary}"></div>
            <div class="p-5 flex flex-col flex-1">
                <div class="flex items-start gap-2 mb-3 flex-wrap">
                    <span class="badge" style="background:${colors.bg};color:${colors.text}">${e.category}</span>
                    ${isFull  ? '<span class="badge" style="background:#FEE2E2;color:#DC2626">Complet</span>' : ''}
                    ${isWarn  ? '<span class="badge" style="background:#FEF3C7;color:#B45309">🔥 Quasi plein</span>' : ''}
                </div>
                <h3 class="font-display font-bold text-base text-slate-900 mb-1 leading-snug">${e.title}</h3>
                <p class="text-xs text-slate-500 mb-1">📅 ${formatDate(e.event_date)}</p>
                <p class="text-xs text-slate-500 mb-3">📍 ${e.location}</p>
                <p class="text-xs text-slate-600 leading-relaxed flex-1">${e.description}</p>
                <div class="mt-4">
                    <div class="flex justify-between text-xs font-display font-bold mb-1">
                        <span class="text-slate-400">Capacité</span>
                        <span style="color:${barColor}" id="places-${e.id}">
                            ${e.registered_count} / ${e.capacity}
                        </span>
                    </div>
                    <div class="cap-bar">
                        <div class="cap-bar-fill" id="bar-${e.id}"
                             style="width:${pct}%; background:${barColor}"></div>
                    </div>
                    ${!isFull ? `<p class="text-xs text-slate-400 mt-1">${e.available_places} place(s) restante(s)</p>` : ''}
                </div>
                <button
                    id="btn-${e.id}"
                    ${isFull ? 'disabled' : `onclick="openRegisterModal(${e.id})"`}
                    class="mt-4 w-full py-2.5 rounded-xl font-display font-bold text-xs text-white tracking-wide
                           ${isFull ? 'opacity-40 cursor-not-allowed' : 'hover:opacity-90 transition'}"
                    style="background:${isFull ? '#94A3B8' : colors.primary}">
                    ${isFull ? 'Complet' : "S'inscrire →"}
                </button>
            </div>
        </div>`;
    }).join('');
}


// ── Utilitaires fournis (inchangés) ──────────────────────────────────────

function showSkeletons(count = 3) {
    const grid = document.getElementById('events-grid');
    if (!grid) return;
    grid.innerHTML = Array.from({ length: count }, () => `
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div class="skeleton h-2 w-full mb-4 -mx-5 -mt-5" style="width:calc(100% + 40px); border-radius:0"></div>
            <div class="skeleton h-5 w-3/4 mb-2 mt-2"></div>
            <div class="skeleton h-3 w-1/2 mb-1"></div>
            <div class="skeleton h-3 w-2/3 mb-4"></div>
            <div class="skeleton h-2 w-full mb-4"></div>
            <div class="skeleton h-9 w-28 rounded-xl"></div>
        </div>`).join('');
}

function showGridError(message) {
    const grid = document.getElementById('events-grid');
    if (!grid) return;
    grid.innerHTML = `
        <div class="col-span-3 text-center py-16">
            <div class="text-5xl mb-4">⚠️</div>
            <p class="font-display font-bold text-red-600">${message}</p>
            <button onclick="loadEvents()"
                    class="mt-4 px-6 py-2 rounded-lg text-sm font-display font-bold text-white"
                    style="background:#2563eb">Réessayer</button>
        </div>`;
}

function showToast(message, type = 'info') {
    const container = document.getElementById('toast-container');
    if (!container) return;
    const toast     = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(() => {
        toast.style.cssText = 'opacity:0; transform:translateX(120%); transition:all .3s ease;';
        setTimeout(() => toast.remove(), 300);
    }, 3500);
}

function setButtonLoading(buttonId, loading, loadingText = 'Chargement…') {
    const btn = document.getElementById(buttonId);
    if (!btn) return;
    btn.disabled = loading;
    if (loading) {
        btn.dataset.originalText = btn.textContent;
        btn.innerHTML = `<span class="spinner"></span> ${loadingText}`;
    } else {
        btn.innerHTML = btn.dataset.originalText || loadingText;
    }
}

function animateCounter(elementId, target) {
    const el = document.getElementById(elementId);
    if (!el) return;
    const start = parseInt(el.textContent) || 0;
    const diff  = target - start;
    const steps = 24;
    let   step  = 0;
    const timer = setInterval(() => {
        step++;
        el.textContent = Math.round(start + diff * (step / steps));
        if (step >= steps) { el.textContent = target; clearInterval(timer); }
    }, 20);
}

function formatDate(dateStr) {
    if (!dateStr) return '—';
    return new Date(dateStr).toLocaleDateString('fr-FR', {
        weekday: 'short', day: 'numeric', month: 'short',
        year: 'numeric', hour: '2-digit', minute: '2-digit'
    }).replace(':', 'h');
}

// Ouvrir/fermer la modale d'inscription
function openRegisterModal(eventId) {
    STATE.selectedEvent = eventId;
    const modal = document.getElementById('register-modal');
    if (modal) {
        modal.classList.remove('hidden');
        document.getElementById('modal-event-id').value = eventId;
    }
}

function closeRegisterModal() {
    const modal = document.getElementById('register-modal');
    if (modal) modal.classList.add('hidden');
    STATE.selectedEvent = null;
}

// ── Initialisation ────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    loadEvents();

    // Démarrer le dashboard si on est sur la page dashboard
    if (document.getElementById('kpi-total')) {
        startDashboard();
    }
});
