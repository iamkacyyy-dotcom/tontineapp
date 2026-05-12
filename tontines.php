<?php
require_once 'db.php';
$pageTitle = 'Tontines';
$db = getDB();
$message = '';

// AJOUTER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'ajouter') {
    $nom       = clean($_POST['nom']);
    $montant   = (float)$_POST['montant_cotisation'];
    $freq      = clean($_POST['frequence']);
    $date      = clean($_POST['date_debut']);
    $desc      = clean($_POST['description']);
    $stmt = $db->prepare("INSERT INTO tontines (nom, montant_cotisation, frequence, date_debut, description) VALUES (?,?,?,?,?)");
    $stmt->bind_param('sdsss', $nom, $montant, $freq, $date, $desc);
    $stmt->execute();
    $message = ['type' => 'success', 'text' => "Tontine « $nom » créée avec succès."];
}

// MODIFIER STATUT
if (isset($_GET['statut']) && isset($_GET['id'])) {
    $id     = (int)$_GET['id'];
    $statut = clean($_GET['statut']);
    $db->query("UPDATE tontines SET statut='$statut' WHERE id=$id");
    $message = ['type' => 'success', 'text' => 'Statut mis à jour.'];
}

// SUPPRIMER
if (isset($_GET['supprimer'])) {
    $id = (int)$_GET['supprimer'];
    $db->query("DELETE FROM tontines WHERE id=$id");
    $message = ['type' => 'warning', 'text' => 'Tontine supprimée.'];
}

// LISTE avec nb de membres + total cotisé
$tontines = $db->query("
    SELECT t.*,
           COUNT(DISTINCT p.id)  AS nb_membres,
           COALESCE(SUM(c.montant), 0) AS total_cotise
    FROM tontines t
    LEFT JOIN participations p ON t.id = p.tontine_id
    LEFT JOIN cotisations    c ON t.id = c.tontine_id AND c.statut = 'payé'
    GROUP BY t.id ORDER BY t.created_at DESC
");

// Stats globales
$stats = $db->query("SELECT
    COUNT(*) as total,
    SUM(statut='active') as actives,
    SUM(statut='terminée') as terminees,
    COALESCE(SUM(montant_cotisation), 0) as total_montants
FROM tontines")->fetch_assoc();

// MEMBRES pour formulaire
$membres = $db->query("SELECT id, nom, prenom FROM membres WHERE statut='actif' ORDER BY nom");

include 'header.php';
?>

<!-- ============================================================
     STYLES — Tontines
============================================================ -->
<style>
  @import url('https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;1,9..40,300&display=swap');

  /* ── Tokens ──────────────────────────────────────────────── */
  :root {
    --ink:       #0d1117;
    --surface:   #ffffff;
    --panel:     #f5f7fa;
    --border:    #e4e8f0;
    --accent:    #1a6cff;
    --accent2:   #00c896;
    --gold:      #f59e0b;
    --danger:    #ff4b6e;
    --text:      #1e2635;
    --muted:     #7a869a;
    --radius:    14px;
    --shadow-sm: 0 2px 8px rgba(26,108,255,.07);
    --shadow-md: 0 8px 32px rgba(26,108,255,.13);
    --shadow-lg: 0 20px 60px rgba(13,17,23,.15);
    --tr:        .22s cubic-bezier(.4,0,.2,1);
  }

  body { font-family: 'DM Sans', sans-serif; background: var(--panel); color: var(--text); }

  /* ── Header ──────────────────────────────────────────────── */
  .tontines-header {
    display: flex; align-items: center;
    justify-content: space-between; flex-wrap: wrap;
    gap: 1rem; margin-bottom: 1.75rem;
  }
  .page-title {
    font-family: 'Syne', sans-serif;
    font-weight: 800;
    font-size: clamp(1.5rem, 3vw, 2rem);
    letter-spacing: -.03em; color: var(--ink); line-height: 1.1;
  }
  .page-subtitle { color: var(--muted); font-size: .9rem; margin-top: .2rem; }

  /* ── Stats strip ─────────────────────────────────────────── */
  .stats-strip {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: .75rem; margin-bottom: 1.75rem;
  }
  .stat-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 1rem 1.25rem;
    display: flex; align-items: center; gap: .85rem;
    transition: transform var(--tr), box-shadow var(--tr);
    animation: slideUp .4s ease both;
  }
  .stat-card:nth-child(2) { animation-delay:.07s; }
  .stat-card:nth-child(3) { animation-delay:.14s; }
  .stat-card:nth-child(4) { animation-delay:.21s; }
  .stat-card:hover { transform:translateY(-3px); box-shadow:var(--shadow-md); }
  .stat-icon {
    width:42px; height:42px; border-radius:10px;
    display:grid; place-items:center; font-size:1.1rem; flex-shrink:0;
  }
  .stat-icon.total    { background:#e8f0ff; color:var(--accent); }
  .stat-icon.active   { background:#d4f7ed; color:var(--accent2); }
  .stat-icon.done     { background:#fce7f3; color:#be185d; }
  .stat-icon.money    { background:#fef9c3; color:var(--gold); }
  .stat-val {
    font-family:'Syne', sans-serif;
    font-size:1.5rem; font-weight:800; line-height:1; color:var(--ink);
  }
  .stat-val.small-val { font-size:1rem; }
  .stat-lbl { font-size:.78rem; color:var(--muted); margin-top:.15rem; }

  /* ── Toolbar (search + filter) ───────────────────────────── */
  .toolbar {
    display: flex; align-items: center; flex-wrap: wrap;
    gap: .75rem; margin-bottom: 1.5rem;
  }
  .search-wrap {
    position:relative; flex: 1; max-width:340px; min-width:200px;
  }
  .search-wrap .s-icon {
    position:absolute; left:13px; top:50%; transform:translateY(-50%);
    color:var(--muted); pointer-events:none; font-size:.85rem;
  }
  .search-wrap input {
    width:100%;
    padding:.6rem 2.5rem .6rem 2.3rem;
    border:1.5px solid var(--border); border-radius:50px;
    background:var(--surface);
    font-family:inherit; font-size:.9rem; color:var(--text);
    transition:border-color var(--tr), box-shadow var(--tr); outline:none;
  }
  .search-wrap input:focus {
    border-color:var(--accent);
    box-shadow:0 0 0 3px rgba(26,108,255,.12);
  }
  .search-wrap .clear-btn {
    position:absolute; right:11px; top:50%; transform:translateY(-50%);
    background:none; border:none; color:var(--muted); cursor:pointer;
    font-size:.8rem; display:none; padding:2px 5px; border-radius:50%;
    transition:color var(--tr), background var(--tr);
  }
  .search-wrap .clear-btn:hover { color:var(--danger); background:#fff0f3; }
  .search-wrap input:not(:placeholder-shown) ~ .clear-btn { display:block; }

  /* Filter pills */
  .filter-pills { display:flex; gap:.4rem; flex-wrap:wrap; }
  .pill {
    padding:.38rem .95rem;
    border-radius:50px;
    border:1.5px solid var(--border);
    background:var(--surface);
    font-family:inherit; font-size:.8rem; font-weight:500;
    color:var(--muted); cursor:pointer;
    transition:all var(--tr);
  }
  .pill:hover { border-color:var(--accent); color:var(--accent); }
  .pill.active {
    background:var(--accent); border-color:var(--accent);
    color:#fff; box-shadow:0 3px 10px rgba(26,108,255,.35);
  }
  .pill.pill-active.active  { background:var(--accent2); border-color:var(--accent2); box-shadow:0 3px 10px rgba(0,200,150,.3); }
  .pill.pill-terminee.active { background:#be185d; border-color:#be185d; box-shadow:0 3px 10px rgba(190,24,93,.3); }

  /* ── Grid de cartes ──────────────────────────────────────── */
  .tontines-grid {
    display:grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap:1.1rem;
  }

  /* ── Carte tontine ───────────────────────────────────────── */
  .tontine-card {
    background:var(--surface);
    border:1px solid var(--border);
    border-radius:var(--radius);
    overflow:hidden;
    display:flex; flex-direction:column;
    transition:transform var(--tr), box-shadow var(--tr);
    animation:cardIn .45s ease both;
    position:relative;
  }
  .tontine-card::before {
    content:'';
    position:absolute; top:0; left:0; right:0;
    height:3px;
    background:linear-gradient(90deg, var(--card-accent-a), var(--card-accent-b));
    opacity:0; transition:opacity var(--tr);
  }
  .tontine-card:hover { transform:translateY(-5px); box-shadow:var(--shadow-md); }
  .tontine-card:hover::before { opacity:1; }

  /* Variantes couleur par statut */
  .tontine-card.status-active   { --card-accent-a:#00c896; --card-accent-b:#1a6cff; }
  .tontine-card.status-terminée { --card-accent-a:#be185d; --card-accent-b:#f59e0b; }
  .tontine-card.status-en-pause { --card-accent-a:#f59e0b; --card-accent-b:#f97316; }

  .card-body  { padding:1.25rem; flex:1; }
  .card-footer-custom {
    padding:.75rem 1.25rem;
    border-top:1px solid var(--border);
    background:var(--panel);
    display:flex; gap:.5rem; align-items:center;
  }

  /* Entête carte */
  .card-head {
    display:flex; align-items:flex-start;
    justify-content:space-between; gap:.5rem;
    margin-bottom:.75rem;
  }
  .tontine-name {
    font-family:'Syne', sans-serif;
    font-weight:700; font-size:1rem;
    color:var(--ink); line-height:1.2;
  }

  /* Badge statut */
  .badge-statut {
    display:inline-flex; align-items:center; gap:.3rem;
    padding:.28rem .7rem; border-radius:50px;
    font-size:.72rem; font-weight:600; white-space:nowrap;
  }
  .badge-statut::before {
    content:''; width:6px; height:6px; border-radius:50%;
  }
  .badge-active   { background:#d4f7ed; color:#067a59; }
  .badge-active::before { background:var(--accent2); animation:pulse 2s infinite; }
  .badge-terminée { background:#fce7f3; color:#9d174d; }
  .badge-terminée::before { background:#ec4899; }
  .badge-en-pause { background:#fef9c3; color:#92600a; }
  .badge-en-pause::before { background:var(--gold); }

  /* Description */
  .tontine-desc {
    color:var(--muted); font-size:.84rem;
    margin-bottom:1rem; line-height:1.4;
    display:-webkit-box; -webkit-line-clamp:2;
    -webkit-box-orient:vertical; overflow:hidden;
  }

  /* Métriques */
  .metrics {
    display:grid; grid-template-columns:repeat(3,1fr);
    gap:.5rem; margin-bottom:.85rem;
  }
  .metric {
    background:var(--panel); border-radius:9px;
    padding:.6rem .5rem; text-align:center;
    transition:background var(--tr);
  }
  .metric:hover { background:#e8f0ff; }
  .metric-val {
    font-family:'Syne', sans-serif;
    font-size:.95rem; font-weight:700; color:var(--ink);
    line-height:1;
  }
  .metric-lbl { font-size:.7rem; color:var(--muted); margin-top:.2rem; }

  /* Progress bar total cotisé */
  .progress-wrap { margin-top:.1rem; }
  .progress-lbl {
    display:flex; justify-content:space-between;
    font-size:.75rem; color:var(--muted); margin-bottom:.3rem;
  }
  .progress-lbl span:last-child { font-weight:600; color:var(--ink); }
  .progress-bar-bg {
    height:5px; background:var(--border); border-radius:99px; overflow:hidden;
  }
  .progress-bar-fill {
    height:100%; background:linear-gradient(90deg, var(--accent2), var(--accent));
    border-radius:99px;
    transition:width 1s cubic-bezier(.4,0,.2,1);
    width:0%;
  }

  /* Infos bas de carte */
  .card-meta {
    display:flex; align-items:center; gap:.4rem;
    font-size:.78rem; color:var(--muted); margin-top:.75rem;
  }
  .card-meta i { font-size:.7rem; }

  /* ── Boutons footer ──────────────────────────────────────── */
  .btn-card {
    flex:1; padding:.48rem .6rem;
    border-radius:8px; border:1.5px solid var(--border);
    background:var(--surface); color:var(--muted);
    font-family:inherit; font-size:.8rem; font-weight:500;
    cursor:pointer; text-align:center; text-decoration:none;
    display:inline-flex; align-items:center; justify-content:center; gap:.35rem;
    transition:all var(--tr);
  }
  .btn-card:hover.cot  { border-color:var(--accent2); color:var(--accent2); background:#d4f7ed; }
  .btn-card:hover.tour { border-color:var(--gold);    color:var(--gold);    background:#fef9c3; }
  .btn-card-del {
    width:32px; height:32px; border-radius:8px;
    border:1.5px solid var(--border); background:var(--surface);
    display:grid; place-items:center; cursor:pointer;
    color:var(--muted); flex-shrink:0; font-size:.8rem;
    transition:all var(--tr);
  }
  .btn-card-del:hover { border-color:var(--danger); color:var(--danger); background:#fff0f3; }

  /* ── Primary button ──────────────────────────────────────── */
  .btn-primary-custom {
    display:inline-flex; align-items:center; gap:.45rem;
    padding:.62rem 1.35rem;
    background:var(--accent); color:#fff;
    border:none; border-radius:50px;
    font-family:'DM Sans', sans-serif; font-weight:500; font-size:.9rem;
    cursor:pointer;
    transition:background var(--tr), transform var(--tr), box-shadow var(--tr);
    box-shadow:0 4px 14px rgba(26,108,255,.35);
    text-decoration:none; white-space:nowrap;
  }
  .btn-primary-custom:hover {
    background:#0050d8; transform:translateY(-2px);
    box-shadow:0 8px 24px rgba(26,108,255,.45); color:#fff;
  }

  /* ── Empty state ─────────────────────────────────────────── */
  .empty-state {
    grid-column:1/-1; text-align:center;
    padding:4rem 1rem; color:var(--muted);
  }
  .empty-icon {
    width:70px; height:70px; border-radius:50%;
    background:#f0f4ff; color:var(--accent);
    font-size:1.8rem; display:grid; place-items:center;
    margin:0 auto 1rem;
  }
  .empty-state p { font-size:.95rem; margin:0; }

  /* ── Modals ──────────────────────────────────────────────── */
  .modal-content  { border-radius:var(--radius); border:none; box-shadow:var(--shadow-lg); overflow:hidden; }
  .modal-header   { background:var(--ink); color:#fff; padding:1.1rem 1.4rem; border:none; }
  .modal-title    { font-family:'Syne', sans-serif; font-weight:700; font-size:1rem; }
  .modal-header .btn-close { filter:invert(1); opacity:.7; }
  .modal-header .btn-close:hover { opacity:1; }
  .modal-body     { padding:1.4rem; background:var(--surface); }
  .modal-footer   { background:var(--panel); border-top:1px solid var(--border); padding:.85rem 1.4rem; }
  .form-label     { font-size:.78rem; font-weight:600; letter-spacing:.04em; color:var(--muted); text-transform:uppercase; margin-bottom:.35rem; }
  .form-control, .form-select {
    border:1.5px solid var(--border); border-radius:9px;
    font-family:inherit; font-size:.9rem; color:var(--text);
    padding:.55rem .85rem;
    transition:border-color var(--tr), box-shadow var(--tr);
  }
  .form-control:focus, .form-select:focus {
    border-color:var(--accent); box-shadow:0 0 0 3px rgba(26,108,255,.12); outline:none;
  }
  /* Montant preview */
  #montant-preview {
    font-family:'Syne', sans-serif; font-size:1.4rem; font-weight:800;
    color:var(--accent2); text-align:center; padding:.6rem;
    background:#d4f7ed; border-radius:9px; display:none; margin-top:.4rem;
    animation:slideUp .3s ease;
  }

  /* ── Confirm overlay ─────────────────────────────────────── */
  #confirm-overlay {
    position:fixed; inset:0;
    background:rgba(13,17,23,.55); backdrop-filter:blur(4px);
    z-index:10000; display:none; place-items:center;
  }
  #confirm-overlay.show { display:grid; }
  #confirm-box {
    background:var(--surface); border-radius:var(--radius);
    padding:2rem; max-width:360px; width:90%;
    box-shadow:var(--shadow-lg);
    animation:scaleIn .3s cubic-bezier(.34,1.56,.64,1);
    text-align:center;
  }
  #confirm-box .confirm-icon {
    width:56px; height:56px; border-radius:50%;
    background:#fff0f3; color:var(--danger); font-size:1.4rem;
    display:grid; place-items:center; margin:0 auto 1rem;
  }
  #confirm-box h6 { font-family:'Syne', sans-serif; font-weight:700; font-size:1.05rem; margin-bottom:.4rem; color:var(--ink); }
  #confirm-box p  { font-size:.88rem; color:var(--muted); margin-bottom:1.4rem; }
  .confirm-actions { display:flex; gap:.6rem; justify-content:center; }
  .btn-cancel {
    padding:.55rem 1.2rem; border-radius:50px;
    border:1.5px solid var(--border); background:var(--surface);
    color:var(--muted); font-family:inherit; cursor:pointer;
    transition:all var(--tr);
  }
  .btn-cancel:hover { border-color:var(--muted); color:var(--text); }
  .btn-confirm-del {
    padding:.55rem 1.2rem; border-radius:50px;
    border:none; background:var(--danger); color:#fff;
    font-family:inherit; cursor:pointer;
    box-shadow:0 4px 12px rgba(255,75,110,.4); transition:all var(--tr);
  }
  .btn-confirm-del:hover { background:#e0003a; transform:translateY(-1px); }

  /* ── Toast ───────────────────────────────────────────────── */
  #toast-container {
    position:fixed; bottom:1.5rem; right:1.5rem;
    z-index:9999; display:flex; flex-direction:column; gap:.5rem;
  }
  .toast-msg {
    display:flex; align-items:center; gap:.75rem;
    padding:.85rem 1.25rem; background:var(--ink); color:#fff;
    border-radius:12px; font-size:.88rem;
    box-shadow:var(--shadow-lg); min-width:260px;
    animation:toastIn .35s cubic-bezier(.34,1.56,.64,1) both;
    border-left:4px solid var(--accent2);
  }
  .toast-msg.warn  { border-left-color:#f59e0b; }
  .toast-msg.out   { animation:toastOut .3s ease forwards; }

  /* ── Responsive ──────────────────────────────────────────── */
  @media (max-width:640px) {
    .tontines-grid { grid-template-columns:1fr; }
    .stats-strip   { grid-template-columns:repeat(2,1fr); }
    .stats-strip .stat-card:last-child { grid-column:1/-1; }
    .toolbar       { flex-direction:column; align-items:stretch; }
    .search-wrap   { max-width:100%; }
  }

  /* ── Keyframes ───────────────────────────────────────────── */
  @keyframes slideUp  { from{opacity:0;transform:translateY(14px)} to{opacity:1;transform:none} }
  @keyframes cardIn   { from{opacity:0;transform:translateY(20px) scale(.97)} to{opacity:1;transform:none} }
  @keyframes scaleIn  { from{opacity:0;transform:scale(.85)} to{opacity:1;transform:none} }
  @keyframes toastIn  { from{opacity:0;transform:translateX(30px) scale(.9)} to{opacity:1;transform:none} }
  @keyframes toastOut { to{opacity:0;transform:translateX(30px) scale(.9)} }
  @keyframes pulse    { 0%,100%{box-shadow:0 0 0 0 rgba(0,200,150,.4)} 50%{box-shadow:0 0 0 4px rgba(0,200,150,0)} }
</style>

<!-- ============================================================
     HTML
============================================================ -->
<div class="tontines-header">
  <div>
    <div class="page-title"><i class="fas fa-piggy-bank me-2" style="color:var(--accent)"></i>Tontines</div>
    <div class="page-subtitle">Créer et gérer vos groupes de tontine</div>
  </div>
  <button class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalAjout">
    <i class="fas fa-plus"></i> Nouvelle tontine
  </button>
</div>

<!-- Stats -->
<div class="stats-strip">
  <div class="stat-card">
    <div class="stat-icon total"><i class="fas fa-piggy-bank"></i></div>
    <div>
      <div class="stat-val" data-count="<?= (int)$stats['total'] ?>">0</div>
      <div class="stat-lbl">Total tontines</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon active"><i class="fas fa-circle-notch fa-spin"></i></div>
    <div>
      <div class="stat-val" data-count="<?= (int)$stats['actives'] ?>">0</div>
      <div class="stat-lbl">Actives</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon done"><i class="fas fa-flag-checkered"></i></div>
    <div>
      <div class="stat-val" data-count="<?= (int)$stats['terminees'] ?>">0</div>
      <div class="stat-lbl">Terminées</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon money"><i class="fas fa-coins"></i></div>
    <div>
      <div class="stat-val small-val" id="totalMontant">—</div>
      <div class="stat-lbl">Total FCFA/tour</div>
    </div>
  </div>
</div>

<!-- Toolbar -->
<div class="toolbar">
  <div class="search-wrap">
    <i class="fas fa-search s-icon"></i>
    <input type="text" id="liveSearch" placeholder="Rechercher une tontine…" autocomplete="off">
    <button class="clear-btn" id="clearSearch"><i class="fas fa-times"></i></button>
  </div>
  <div class="filter-pills">
    <button class="pill active" data-filter="all">Toutes</button>
    <button class="pill pill-active" data-filter="active">Actives</button>
    <button class="pill pill-terminee" data-filter="terminée">Terminées</button>
    <button class="pill" data-filter="en-pause">En pause</button>
  </div>
</div>

<?php if ($message): ?>
<div id="php-flash" data-type="<?= $message['type'] ?>" data-text="<?= htmlspecialchars($message['text']) ?>"></div>
<?php endif; ?>

<!-- Grille -->
<div class="tontines-grid" id="tontinesGrid">

<?php
$tontines->data_seek(0);
$cardIdx = 0;
while ($t = $tontines->fetch_assoc()):
    $statusClass = 'status-' . strtolower(str_replace(' ', '-', $t['statut']));
    $maxCotis = $t['montant_cotisation'] * max($t['nb_membres'], 1);
    $pct = $maxCotis > 0 ? min(100, round(($t['total_cotise'] / $maxCotis) * 100)) : 0;
    $delay = $cardIdx * 0.06;
?>
<div class="tontine-card <?= $statusClass ?>"
     data-nom="<?= strtolower(htmlspecialchars($t['nom'])) ?>"
     data-statut="<?= strtolower(str_replace(' ', '-', $t['statut'])) ?>"
     style="animation-delay:<?= $delay ?>s">

  <div class="card-body">
    <div class="card-head">
      <div class="tontine-name"><?= htmlspecialchars($t['nom']) ?></div>
      <span class="badge-statut badge-<?= strtolower(str_replace(' ','',str_replace('-','', $t['statut']))) ?>
                   badge-<?= htmlspecialchars($t['statut']) ?>">
        <?= ucfirst($t['statut']) ?>
      </span>
    </div>

    <div class="tontine-desc"><?= htmlspecialchars($t['description'] ?: 'Aucune description.') ?></div>

    <div class="metrics">
      <div class="metric">
        <div class="metric-val"><?= $t['nb_membres'] ?></div>
        <div class="metric-lbl">Membres</div>
      </div>
      <div class="metric">
        <div class="metric-val" style="font-size:.82rem"><?= number_format($t['montant_cotisation'],0,',',' ') ?></div>
        <div class="metric-lbl">FCFA/tour</div>
      </div>
      <div class="metric">
        <div class="metric-val" style="font-size:.82rem"><?= ucfirst($t['frequence']) ?></div>
        <div class="metric-lbl">Fréquence</div>
      </div>
    </div>

    <!-- Barre de progression cotisations -->
    <div class="progress-wrap">
      <div class="progress-lbl">
        <span>Cotisations collectées</span>
        <span><?= number_format($t['total_cotise'],0,',',' ') ?> FCFA</span>
      </div>
      <div class="progress-bar-bg">
        <div class="progress-bar-fill" data-pct="<?= $pct ?>"></div>
      </div>
    </div>

    <div class="card-meta">
      <i class="fas fa-calendar-alt"></i>
      Début : <?= date('d/m/Y', strtotime($t['date_debut'])) ?>
      &nbsp;·&nbsp;
      <i class="fas fa-hashtag"></i>ID <?= $t['id'] ?>
    </div>
  </div>

  <div class="card-footer-custom">
    <a href="cotisations.php?tontine=<?= $t['id'] ?>" class="btn-card cot">
      <i class="fas fa-wallet"></i>Cotisations
    </a>
    <a href="tours.php?tontine=<?= $t['id'] ?>" class="btn-card tour">
      <i class="fas fa-trophy"></i>Tours
    </a>
    <button class="btn-card-del"
      onclick="confirmDelete(<?= $t['id'] ?>, '<?= htmlspecialchars($t['nom']) ?>')"
      title="Supprimer">
      <i class="fas fa-trash"></i>
    </button>
  </div>
</div>
<?php $cardIdx++; endwhile; ?>

  <div class="empty-state" id="emptyState" style="display:none">
    <div class="empty-icon"><i class="fas fa-piggy-bank"></i></div>
    <p>Aucune tontine ne correspond à votre recherche.</p>
  </div>
</div>

<!-- MODAL CRÉATION -->
<div class="modal fade" id="modalAjout" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content">
    <form method="POST">
    <input type="hidden" name="action" value="ajouter">
    <div class="modal-header">
      <h5 class="modal-title"><i class="fas fa-piggy-bank me-2"></i>Nouvelle tontine</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body row g-3">
      <div class="col-12">
        <label class="form-label">Nom de la tontine *</label>
        <input type="text" name="nom" class="form-control" required placeholder="Ex : Tontine du Quartier Bali">
      </div>
      <div class="col-6">
        <label class="form-label">Montant cotisation (FCFA) *</label>
        <input type="number" name="montant_cotisation" id="montantInput" class="form-control" required min="1000" step="500" placeholder="5 000">
        <div id="montant-preview"></div>
      </div>
      <div class="col-6">
        <label class="form-label">Fréquence</label>
        <select name="frequence" class="form-select">
          <option value="hebdomadaire">📅 Hebdomadaire</option>
          <option value="bimensuel">🗓 Bimensuel</option>
          <option value="mensuel" selected>📆 Mensuel</option>
        </select>
      </div>
      <div class="col-6">
        <label class="form-label">Date de début *</label>
        <input type="date" name="date_debut" class="form-control" required value="<?= date('Y-m-d') ?>">
      </div>
      <div class="col-12">
        <label class="form-label">Description</label>
        <textarea name="description" class="form-control" rows="2" placeholder="Description optionnelle…"></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn-cancel" data-bs-dismiss="modal">Annuler</button>
      <button type="submit" class="btn-primary-custom"><i class="fas fa-save me-1"></i>Créer la tontine</button>
    </div>
    </form>
  </div></div>
</div>

<!-- Confirm overlay -->
<div id="confirm-overlay">
  <div id="confirm-box">
    <div class="confirm-icon"><i class="fas fa-trash"></i></div>
    <h6>Supprimer cette tontine ?</h6>
    <p id="confirm-name">Toutes les cotisations et tours associés seront perdus.</p>
    <div class="confirm-actions">
      <button class="btn-cancel" onclick="closeConfirm()">Annuler</button>
      <a href="#" id="confirm-yes" class="btn-confirm-del"><i class="fas fa-trash me-1"></i>Supprimer</a>
    </div>
  </div>
</div>

<!-- Toast container -->
<div id="toast-container"></div>

<!-- ============================================================
     JAVASCRIPT
============================================================ -->
<script>
/* ── 1. Count-up stats ───────────────────────────────────── */
document.querySelectorAll('[data-count]').forEach(el => {
  const target = parseInt(el.dataset.count, 10);
  if (!target) { el.textContent = '0'; return; }
  let n = 0, step = Math.ceil(target / 30);
  const t = setInterval(() => {
    n = Math.min(n + step, target);
    el.textContent = n;
    if (n >= target) clearInterval(t);
  }, 28);
});

/* Total montants formaté */
(function() {
  const raw = <?= (int)$stats['total_montants'] ?>;
  const el  = document.getElementById('totalMontant');
  if (!raw) { el.textContent = '0'; return; }
  let n = 0;
  const step = Math.ceil(raw / 40);
  const t = setInterval(() => {
    n = Math.min(n + step, raw);
    el.textContent = new Intl.NumberFormat('fr-FR').format(n);
    if (n >= raw) clearInterval(t);
  }, 22);
})();

/* ── 2. Progress bars animées ────────────────────────────── */
requestAnimationFrame(() => {
  setTimeout(() => {
    document.querySelectorAll('.progress-bar-fill').forEach(bar => {
      bar.style.width = bar.dataset.pct + '%';
    });
  }, 300);
});

/* ── 3. Recherche live ────────────────────────────────────── */
const searchInput = document.getElementById('liveSearch');
const clearBtn    = document.getElementById('clearSearch');
const grid        = document.getElementById('tontinesGrid');
const emptyState  = document.getElementById('emptyState');
let activeFilter  = 'all';

function applyFilters() {
  const q = searchInput.value.toLowerCase().trim();
  const cards = grid.querySelectorAll('.tontine-card');
  let visible = 0;
  cards.forEach(card => {
    const matchSearch = !q || card.dataset.nom.includes(q);
    const matchFilter = activeFilter === 'all' || card.dataset.statut === activeFilter;
    const show = matchSearch && matchFilter;
    card.style.display = show ? '' : 'none';
    if (show) visible++;
  });
  emptyState.style.display = visible === 0 ? 'block' : 'none';
}

searchInput.addEventListener('input', applyFilters);
clearBtn.addEventListener('click', () => { searchInput.value = ''; applyFilters(); searchInput.focus(); });

/* ── 4. Filtre par statut ────────────────────────────────── */
document.querySelectorAll('.pill').forEach(pill => {
  pill.addEventListener('click', () => {
    document.querySelectorAll('.pill').forEach(p => p.classList.remove('active'));
    pill.classList.add('active');
    activeFilter = pill.dataset.filter;
    applyFilters();
  });
});

/* ── 5. Preview montant dans modal ───────────────────────── */
const montantInput   = document.getElementById('montantInput');
const montantPreview = document.getElementById('montant-preview');
if (montantInput) {
  montantInput.addEventListener('input', function() {
    const v = parseFloat(this.value);
    if (v && v >= 1000) {
      montantPreview.textContent = new Intl.NumberFormat('fr-FR').format(v) + ' FCFA';
      montantPreview.style.display = 'block';
    } else {
      montantPreview.style.display = 'none';
    }
  });
}

/* ── 6. Confirm suppression ──────────────────────────────── */
function confirmDelete(id, name) {
  document.getElementById('confirm-name').textContent =
    `Supprimer « ${name} » ? Toutes les données associées seront perdues.`;
  document.getElementById('confirm-yes').href = `?supprimer=${id}`;
  document.getElementById('confirm-overlay').classList.add('show');
}
function closeConfirm() {
  document.getElementById('confirm-overlay').classList.remove('show');
}
document.getElementById('confirm-overlay').addEventListener('click', function(e) {
  if (e.target === this) closeConfirm();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeConfirm(); });

/* ── 7. Toast ────────────────────────────────────────────── */
function showToast(text, type = 'success') {
  const icons = { success: 'fas fa-check-circle', warning: 'fas fa-exclamation-triangle' };
  const toast = document.createElement('div');
  toast.className = `toast-msg${type === 'warning' ? ' warn' : ''}`;
  toast.innerHTML = `<i class="${icons[type] || icons.success}"></i><span>${text}</span>`;
  document.getElementById('toast-container').appendChild(toast);
  setTimeout(() => { toast.classList.add('out'); setTimeout(() => toast.remove(), 320); }, 3500);
}
const flash = document.getElementById('php-flash');
if (flash) { showToast(flash.dataset.text, flash.dataset.type); flash.remove(); }

/* ── 8. Raccourci Ctrl+K ─────────────────────────────────── */
document.addEventListener('keydown', e => {
  if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
    e.preventDefault(); searchInput.focus(); searchInput.select();
  }
});
</script>

<?php include 'footer.php'; ?>