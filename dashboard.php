<?php
/**
 * EventHub Pro — dashboard.php
 * Dashboard organisateur — temps réel (Partie 4.2)
 */
session_start();
// En production, décommenter :
// if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'organizer') {
//     header('Location: index.php'); exit;
// }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Organisateur — EventHub Pro</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap');
        body { font-family: 'Inter', sans-serif; }
        .kpi-card { transition: transform .2s ease; }
        .kpi-card:hover { transform: translateY(-2px); }
        .kpi-value { transition: color .3s ease; }
        #toast-container { position: fixed; bottom: 1.5rem; right: 1.5rem; z-index: 100; display: flex; flex-direction: column; gap: .5rem; }
        .toast { padding: .75rem 1.25rem; border-radius: .75rem; font-size: .85rem; font-weight: 600;
                 box-shadow: 0 4px 16px rgba(0,0,0,.12); min-width: 200px; }
        .toast.success { background:#dcfce7; color:#15803d; }
        .toast.error   { background:#fee2e2; color:#dc2626; }
        .toast.info    { background:#dbeafe; color:#1d4ed8; }
    </style>
</head>
<body class="bg-slate-50 min-h-screen">

<div class="max-w-5xl mx-auto p-6">
    <!-- En-tête -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-2xl font-extrabold text-slate-900">Dashboard Organisateur</h1>
            <p id="last-update" class="text-sm text-slate-400 mt-1">Chargement…</p>
        </div>
        <a href="index.php" class="px-4 py-2 text-sm font-bold text-blue-600 bg-blue-50 rounded-xl hover:bg-blue-100 transition">
            ← Retour aux événements
        </a>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
        <div class="kpi-card bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <p class="text-xs text-slate-400 font-semibold uppercase tracking-wide">Total inscrits</p>
            <p id="kpi-total" class="kpi-value text-3xl font-extrabold text-slate-900 mt-1">—</p>
        </div>
        <div class="kpi-card bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <p class="text-xs text-slate-400 font-semibold uppercase tracking-wide">Nouveaux 24h</p>
            <p id="kpi-new-24h" class="kpi-value text-3xl font-extrabold text-green-600 mt-1">—</p>
        </div>
        <div class="kpi-card bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <p class="text-xs text-slate-400 font-semibold uppercase tracking-wide">Taux moyen</p>
            <p id="kpi-taux" class="kpi-value text-3xl font-extrabold text-blue-600 mt-1">—</p>
        </div>
        <div class="kpi-card bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <p class="text-xs text-slate-400 font-semibold uppercase tracking-wide">Alertes 80%</p>
            <p id="kpi-alertes" class="kpi-value text-3xl font-extrabold text-orange-500 mt-1">—</p>
        </div>
    </div>

    <!-- Top 3 -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm mb-8">
        <h2 class="font-extrabold text-slate-900 mb-4">🏆 Top 3 — Événements les plus remplis</h2>
        <div id="top3-list" class="flex flex-col gap-3">
            <p class="text-slate-400 text-sm">Chargement…</p>
        </div>
    </div>

    <!-- Message d'erreur -->
    <div id="error-banner" class="hidden bg-red-50 border border-red-200 rounded-xl p-4 mb-4">
        <p class="text-red-600 text-sm font-semibold">⚠️ Erreur de chargement — nouvelle tentative dans 10s</p>
    </div>
</div>

<div id="toast-container"></div>

<script src="assets/js/app.js"></script>
<script>
    // Le dashboard démarre automatiquement si #kpi-total est présent (voir app.js)
</script>
</body>
</html>
