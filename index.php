<?php
// ═══════════════════════════════════════════════════════════
//  index.php  —  Dashboard administrateur
// ═══════════════════════════════════════════════════════════
session_start();

// ── Guard session ──────────────────────────────────────────
if (empty($_SESSION['user'])) {
    header('Location: login.php?reason=session_expired');
    exit;
}

// ── CSRF token ─────────────────────────────────────────────
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ── Déconnexion ────────────────────────────────────────────
if (
    isset($_GET['logout']) &&
    $_GET['logout'] === '1' &&
    isset($_GET['token']) &&
    hash_equals($_SESSION['csrf_token'], $_GET['token'])
) {
    $loggedOutName = $_SESSION['user']['prenom'] ?? '';
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: login.php?msg=logged_out&user=' . urlencode($loggedOutName));
    exit;
}

require_once 'db.php';
$db = getDB();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function fmt($n): string      { return number_format((float)$n, 0, ',', ' ') . ' F'; }

// ── Traitement : Valider / Rejeter un versement ────────────
$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = $_POST['action']       ?? '';
    $cotisId     = (int)($_POST['cotis_id'] ?? 0);
    $motifRejet  = trim($_POST['motif']    ?? '');

    if (in_array($action, ['valider', 'rejeter']) && $cotisId > 0) {

        // Récupérer les infos de la cotisation
        $cotisInfo = $db->query("
            SELECT c.*, m.prenom, m.nom, m.id as mid, t.nom as tontine_nom
            FROM cotisations c
            JOIN membres m ON c.membre_id = m.id
            JOIN tontines t ON c.tontine_id = t.id
            WHERE c.id = $cotisId AND c.statut = 'en_attente'
            LIMIT 1
        ")->fetch_assoc();

        if ($cotisInfo) {
            $membreId   = (int)$cotisInfo['mid'];
            $montantFmt = number_format((float)$cotisInfo['montant'], 0, ',', ' ');
            $tontineNom = $cotisInfo['tontine_nom'];
            $prenomNom  = $cotisInfo['prenom'] . ' ' . $cotisInfo['nom'];

            if ($action === 'valider') {
                $db->query("UPDATE cotisations SET statut='payee', date_validation=NOW() WHERE id=$cotisId");

                $msg = $db->real_escape_string(
                    "Votre versement de {$montantFmt} FCFA pour la tontine « {$tontineNom} » a été validé par l'administrateur. Merci !"
                );
                $db->query("INSERT INTO notifications (membre_id, titre, message, type)
                            VALUES ($membreId, 'Versement validé ✅', '$msg', 'success')");

                $flash = ['type'=>'success', 'text'=>"Versement de {$montantFmt} FCFA de {$prenomNom} validé avec succès."];

            } elseif ($action === 'rejeter') {
                $db->query("UPDATE cotisations SET statut='retard', date_validation=NOW() WHERE id=$cotisId");

                $raison = $motifRejet ?: 'Aucun motif précisé.';
                $msg    = $db->real_escape_string(
                    "Votre versement de {$montantFmt} FCFA pour la tontine « {$tontineNom} » a été rejeté. Motif : {$raison}"
                );
                $db->query("INSERT INTO notifications (membre_id, titre, message, type)
                            VALUES ($membreId, 'Versement rejeté ❌', '$msg', 'danger')");

                // Supprimer le fichier preuve si rejet définitif
                if (!empty($cotisInfo['preuve_paiement']) && file_exists($cotisInfo['preuve_paiement'])) {
                    // Optionnel : garder le fichier pour archivage
                    // unlink($cotisInfo['preuve_paiement']);
                }
                $flash = ['type'=>'error', 'text'=>"Versement de {$montantFmt} FCFA de {$prenomNom} rejeté."];
            }
        } else {
            $flash = ['type'=>'error', 'text'=>'Cotisation introuvable ou déjà traitée.'];
        }
    }
}

// ── Stats globales ─────────────────────────────────────────
$stats['membres']     = $db->query("SELECT COUNT(*) as n FROM membres WHERE statut='actif'")->fetch_assoc()['n'];
$stats['tontines']    = $db->query("SELECT COUNT(*) as n FROM tontines WHERE statut='active'")->fetch_assoc()['n'];
$stats['cotisations'] = $db->query("SELECT COALESCE(SUM(montant),0) as n FROM cotisations WHERE statut='payee'")->fetch_assoc()['n'];
$stats['retards']     = $db->query("SELECT COUNT(*) as n FROM cotisations WHERE statut='retard'")->fetch_assoc()['n'];
$stats['en_attente']  = (int)$db->query("SELECT COUNT(*) as n FROM cotisations WHERE statut='en_attente'")->fetch_assoc()['n'];

// ── Versements en attente de validation ───────────────────
$versementsAttente = $db->query("
    SELECT c.id, c.montant, c.date_paiement, c.type_paiement, c.reference_paiement, c.preuve_paiement,
           m.prenom, m.nom, m.telephone, t.nom as tontine_nom, t.montant_cotisation
    FROM cotisations c
    JOIN membres m ON c.membre_id = m.id
    JOIN tontines t ON c.tontine_id = t.id
    WHERE c.statut = 'en_attente'
    ORDER BY c.date_paiement ASC
");
$versementsAttenteRows = [];
while ($r = $versementsAttente->fetch_assoc()) $versementsAttenteRows[] = $r;

// ── Graphique 6 mois ───────────────────────────────────────
$graphData = $db->query("
    SELECT DATE_FORMAT(date_paiement,'%b %Y') as mois, SUM(montant) as total
    FROM cotisations WHERE statut='payee'
      AND date_paiement >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(date_paiement,'%Y-%m')
    ORDER BY date_paiement ASC
");
$labels=[]; $totaux=[];
while ($r=$graphData->fetch_assoc()){ $labels[]=$r['mois']; $totaux[]=(int)$r['total']; }

// ── Prochains tours ────────────────────────────────────────
$prochainsTours = $db->query("
    SELECT t.numero_tour, t.date_prevue, m.nom, m.prenom, ton.nom as tontine_nom
    FROM tours t JOIN membres m ON t.membre_id=m.id
    JOIN tontines ton ON t.tontine_id=ton.id
    WHERE t.statut='en_attente' ORDER BY t.date_prevue ASC LIMIT 5
");
$tourRows=[];
while ($r=$prochainsTours->fetch_assoc()) $tourRows[]=$r;

// ── Dernières cotisations validées ────────────────────────
$cotisQuery = $db->query("
    SELECT c.montant, c.date_paiement, c.statut, m.nom, m.prenom, ton.nom as tontine_nom
    FROM cotisations c JOIN membres m ON c.membre_id=m.id
    JOIN tontines ton ON c.tontine_id=ton.id
    ORDER BY c.date_paiement DESC LIMIT 12
");
$cotisRows=[];
while ($r=$cotisQuery->fetch_assoc()) $cotisRows[]=$r;

// ── Activité récente ───────────────────────────────────────
$activityQuery = $db->query("
    SELECT CONCAT(m.prenom,' ',m.nom) as acteur, ton.nom as cible,
           c.montant as valeur, c.date_paiement as date_evt, c.statut
    FROM cotisations c JOIN membres m ON c.membre_id=m.id
    JOIN tontines ton ON c.tontine_id=ton.id
    ORDER BY c.date_paiement DESC LIMIT 7
");
$activityRows=[];
while ($r=$activityQuery->fetch_assoc()) $activityRows[]=$r;

// ── Notifs non lues admin ─────────────────────────────────
$nbNotifs = (int)($db->query("SELECT COUNT(*) as n FROM notifications WHERE lu=0")->fetch_assoc()['n'] ?? 0);

// ── Session ────────────────────────────────────────────────
$isAdmin   = $_SESSION['user']['role']==='admin';
$userName  = $_SESSION['user']['prenom'] ?? 'Admin';
$userEmail = $_SESSION['user']['email']  ?? 'admin@tontineapp.cm';
$userNom   = $_SESSION['user']['nom']    ?? '';
$userRole  = $isAdmin ? 'Administrateur' : 'Membre';
$userInit  = strtoupper(substr($userName,0,1).substr($userNom,0,1));
$lastLogin = isset($_SESSION['user']['last_login'])
             ? date('d/m/Y à H:i', strtotime($_SESSION['user']['last_login']))
             : date('d/m/Y à H:i');

$logoutUrl = '?logout=1&token=' . urlencode($csrfToken);
?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark" data-lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>TontineApp — Tableau de bord Admin</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<style>
/* ════════════════════════════════════════
   TOKENS
════════════════════════════════════════ */
:root {
  --sb-w:      258px;  --sb-mini: 66px;  --top-h: 62px;
  --bg:#080c14; --bg-sb:#0c1220; --bg-sb-sec:rgba(255,255,255,.032);
  --bg-card:#101828; --bg-input:#141f31; --bg-hover:rgba(255,255,255,.042);
  --bdr:rgba(255,255,255,.072); --bdr-md:rgba(255,255,255,.13);
  --sb-text:#8b9cb5; --sb-text-on:#f1f5f9; --sb-sep:#2e3e54;
  --gold:#f0b429;   --gold-d:rgba(240,180,41,.14);
  --blue:#3b82f6;   --blue-d:rgba(59,130,246,.14);
  --green:#10b981;  --green-d:rgba(16,185,129,.14);
  --red:#ef4444;    --red-d:rgba(239,68,68,.14);
  --orange:#f97316; --orange-d:rgba(249,115,22,.14);
  --purple:#a78bfa; --purple-d:rgba(167,139,250,.14);
  --cyan:#22d3ee;   --cyan-d:rgba(34,211,238,.14);
  --t1:#f1f5f9; --t2:#8b9cb5; --t3:#4b5e78;
  --r:12px; --r-sm:8px;
  --ease:cubic-bezier(.4,0,.2,1); --dur:.26s;
}
[data-theme="light"]{
  --bg:#eef2f8; --bg-sb:#ffffff; --bg-sb-sec:rgba(0,0,0,.028);
  --bg-card:#ffffff; --bg-input:#f3f6fb; --bg-hover:rgba(0,0,0,.038);
  --bdr:rgba(0,0,0,.09); --bdr-md:rgba(0,0,0,.15);
  --sb-text:#64748b; --sb-text-on:#0f172a; --sb-sep:#e2e8f0;
  --t1:#0f172a; --t2:#475569; --t3:#94a3b8;
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;font-family:'Sora',sans-serif}
body{background:var(--bg);color:var(--t1);overflow:hidden;transition:background var(--dur) var(--ease)}
a{text-decoration:none;color:inherit}
button{font-family:'Sora',sans-serif}
::-webkit-scrollbar{width:4px;height:4px}
::-webkit-scrollbar-thumb{background:var(--t3);border-radius:2px}

/* ════ SHELL ════ */
.shell{display:flex;height:100vh;overflow:hidden}

/* ════ SIDEBAR ════ */
.sidebar{
  width:var(--sb-w);min-width:var(--sb-w);background:var(--bg-sb);
  border-right:1px solid var(--bdr);display:flex;flex-direction:column;
  height:100vh;position:relative;z-index:200;overflow:hidden;
  transition:width var(--dur) var(--ease),min-width var(--dur) var(--ease),transform var(--dur) var(--ease);
}
.sidebar.mini{width:var(--sb-mini);min-width:var(--sb-mini)}
.sb-brand{height:var(--top-h);display:flex;align-items:center;gap:.85rem;padding:0 1.15rem;border-bottom:1px solid var(--bdr);flex-shrink:0;overflow:hidden}
.sb-logo{width:36px;height:36px;border-radius:10px;flex-shrink:0;background:linear-gradient(135deg,var(--gold),#f97316);display:flex;align-items:center;justify-content:center;font-size:1.1rem;box-shadow:0 4px 16px rgba(240,180,41,.28)}
.sb-name{overflow:hidden;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sb-name strong{display:block;font-size:.95rem;font-weight:800;letter-spacing:-.03em;white-space:nowrap;color:var(--sb-text-on)}
.sb-name span{display:block;font-size:.64rem;color:var(--gold);font-weight:700;letter-spacing:.1em;text-transform:uppercase;white-space:nowrap}
.sidebar.mini .sb-name{opacity:0;width:0}
.sb-toggle{position:absolute;top:calc(var(--top-h)/2);right:-13px;transform:translateY(-50%);width:26px;height:26px;border-radius:50%;background:var(--bg-card);border:1px solid var(--bdr-md);color:var(--t2);cursor:pointer;font-size:.62rem;display:flex;align-items:center;justify-content:center;transition:all var(--dur) var(--ease);z-index:10;box-shadow:0 2px 10px rgba(0,0,0,.25)}
.sb-toggle:hover{background:var(--blue);color:#fff;border-color:var(--blue)}
.sidebar.mini .sb-toggle i{transform:rotate(180deg)}
.sb-body{flex:1;overflow-y:auto;overflow-x:hidden;padding:.75rem 0}
.sb-sep{font-size:.6rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--sb-sep);padding:.55rem 1.2rem .25rem;white-space:nowrap;transition:opacity var(--dur) var(--ease)}
.sidebar.mini .sb-sep{opacity:0}
.nav-link{display:flex;align-items:center;gap:.8rem;padding:.58rem 1rem;margin:.06rem .5rem;border-radius:var(--r-sm);color:var(--sb-text);font-size:.82rem;font-weight:500;white-space:nowrap;overflow:hidden;position:relative;transition:background var(--dur) var(--ease),color var(--dur) var(--ease)}
.nav-link:hover{background:var(--bg-hover);color:var(--sb-text-on)}
.nav-link.on{background:var(--blue-d);color:var(--blue);font-weight:700}
.nav-link.on::before{content:'';position:absolute;left:0;top:22%;bottom:22%;width:3px;background:var(--blue);border-radius:0 3px 3px 0}
.nav-link.adm.on{background:var(--purple-d);color:var(--purple)}
.nav-link.adm.on::before{background:var(--purple)}
.nav-link.warn.on{background:var(--orange-d);color:var(--orange)}
.nav-link.warn.on::before{background:var(--orange)}
.nav-link .ni{width:32px;height:32px;border-radius:8px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:.88rem;transition:background var(--dur) var(--ease)}
.nav-link:hover .ni,.nav-link.on .ni{background:var(--bg-sb-sec)}
.nav-lbl{flex:1;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sidebar.mini .nav-lbl{opacity:0;width:0}
.sidebar.mini .nav-link{justify-content:center;padding:.58rem;margin:.06rem .68rem}
.nb{background:var(--red);color:#fff;border-radius:999px;font-size:.6rem;font-weight:700;padding:.08rem .38rem;flex-shrink:0;transition:opacity var(--dur) var(--ease)}
.nb.orange{background:var(--orange)}
.sidebar.mini .nb{display:none}
.sidebar.mini .nav-link::after{content:attr(data-tip);position:absolute;left:calc(100% + 10px);top:50%;transform:translateY(-50%);background:var(--bg-card);border:1px solid var(--bdr-md);color:var(--t1);font-size:.74rem;font-weight:600;padding:.3rem .7rem;border-radius:7px;white-space:nowrap;pointer-events:none;opacity:0;transition:opacity .15s;z-index:999;box-shadow:0 6px 22px rgba(0,0,0,.3)}
.sidebar.mini .nav-link:hover::after{opacity:1}
.nav-link.logout-sb{color:var(--red)}
.nav-link.logout-sb:hover{background:var(--red-d);color:var(--red)}
.sb-foot{border-top:1px solid var(--bdr);padding:.8rem 1rem;display:flex;align-items:center;gap:.7rem;flex-shrink:0;overflow:hidden}
.sb-av{width:36px;height:36px;border-radius:10px;flex-shrink:0;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.82rem;font-weight:700;color:#fff}
.sb-pi{overflow:hidden;flex:1;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sb-pn{font-size:.81rem;font-weight:700;color:var(--sb-text-on);white-space:nowrap}
.sb-pr{font-size:.67rem;color:var(--sb-text);white-space:nowrap}
.sidebar.mini .sb-pi{opacity:0;width:0}
.sidebar.mini .sb-foot{justify-content:center}

/* ════ MAIN ════ */
.main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0}

/* ════ TOPBAR ════ */
.topbar{height:var(--top-h);min-height:var(--top-h);background:rgba(8,12,20,.88);border-bottom:1px solid var(--bdr);backdrop-filter:blur(14px);display:flex;align-items:center;gap:.7rem;padding:0 1.5rem;z-index:100;flex-shrink:0;transition:background var(--dur) var(--ease)}
[data-theme="light"] .topbar{background:rgba(238,242,248,.9)}
.tp-burger{display:none;width:36px;height:36px;border-radius:var(--r-sm);background:none;border:1px solid var(--bdr);color:var(--t2);cursor:pointer;font-size:.95rem;align-items:center;justify-content:center;transition:all var(--dur) var(--ease)}
.tp-burger:hover{background:var(--bg-hover);color:var(--t1)}
.breadcrumb{display:flex;align-items:center;gap:.4rem;font-size:.78rem;color:var(--t2);flex-shrink:0}
.breadcrumb .cur{color:var(--t1);font-weight:700}
.breadcrumb .sep{color:var(--t3)}
.tp-search{flex:1;max-width:320px;margin:0 auto;position:relative}
.tp-search input{width:100%;background:var(--bg-input);border:1px solid var(--bdr);color:var(--t1);border-radius:999px;padding:.4rem 1rem .4rem 2.3rem;font-size:.79rem;font-family:'Sora',sans-serif;outline:none;transition:border-color .2s,box-shadow .2s}
.tp-search input::placeholder{color:var(--t3)}
.tp-search input:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.tp-search .si{position:absolute;left:.8rem;top:50%;transform:translateY(-50%);color:var(--t3);font-size:.76rem;pointer-events:none}
.tp-right{display:flex;align-items:center;gap:.45rem;margin-left:auto}
.icon-btn{width:36px;height:36px;border-radius:var(--r-sm);background:none;border:1px solid var(--bdr);color:var(--t2);cursor:pointer;font-size:.88rem;display:flex;align-items:center;justify-content:center;position:relative;transition:all var(--dur) var(--ease)}
.icon-btn:hover{background:var(--bg-hover);color:var(--t1);border-color:var(--bdr-md)}
.ndot{position:absolute;top:5px;right:5px;width:7px;height:7px;border-radius:50%;background:var(--red);border:2px solid var(--bg);animation:ndot-pulse 2s ease infinite}
@keyframes ndot-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 4px rgba(239,68,68,0)}}
.lang-wrap{position:relative}
.lang-btn{display:flex;align-items:center;gap:.3rem;background:none;border:1px solid var(--bdr);color:var(--t2);border-radius:var(--r-sm);padding:0 .7rem;height:36px;font-size:.75rem;font-weight:700;cursor:pointer;transition:all var(--dur) var(--ease)}
.lang-btn:hover{background:var(--bg-hover);color:var(--t1);border-color:var(--bdr-md)}
.lang-dd{position:absolute;top:calc(100% + .45rem);right:0;background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:var(--r);min-width:145px;overflow:hidden;box-shadow:0 18px 52px rgba(0,0,0,.4);opacity:0;visibility:hidden;transform:translateY(-5px);transition:all .2s;z-index:999}
.lang-dd.open{opacity:1;visibility:visible;transform:translateY(0)}
.lang-opt{display:flex;align-items:center;gap:.6rem;padding:.58rem 1rem;font-size:.79rem;font-weight:500;cursor:pointer;color:var(--t2);transition:background var(--dur) var(--ease),color var(--dur) var(--ease)}
.lang-opt:hover{background:var(--bg-hover);color:var(--t1)}
.lang-opt.on{color:var(--blue);font-weight:700}
.user-wrap{position:relative}
.user-chip{display:flex;align-items:center;gap:.5rem;background:var(--bg-input);border:1px solid var(--bdr);border-radius:999px;padding:.25rem .7rem .25rem .25rem;cursor:pointer;transition:border-color var(--dur) var(--ease),background var(--dur) var(--ease);user-select:none}
.user-chip:hover{border-color:var(--bdr-md);background:var(--bg-hover)}
.user-chip.open{border-color:var(--blue);box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.chip-av{width:27px;height:27px;border-radius:50%;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.68rem;font-weight:700;color:#fff;flex-shrink:0}
.chip-name{font-size:.76rem;font-weight:700;color:var(--t1)}
.chip-caret{font-size:.52rem;color:var(--t3);margin-left:.1rem;transition:transform var(--dur) var(--ease)}
.user-chip.open .chip-caret{transform:rotate(180deg)}
.user-dd{position:absolute;top:calc(100% + .5rem);right:0;width:245px;background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:var(--r);overflow:hidden;box-shadow:0 20px 55px rgba(0,0,0,.4);opacity:0;visibility:hidden;transform:translateY(-6px) scale(.98);transform-origin:top right;transition:all .22s;z-index:1000}
.user-dd.open{opacity:1;visibility:visible;transform:translateY(0) scale(1)}
.udd-head{padding:.85rem 1rem;background:linear-gradient(135deg,rgba(59,130,246,.08),rgba(167,139,250,.06));border-bottom:1px solid var(--bdr)}
.udd-av-wrap{display:flex;align-items:center;gap:.65rem;margin-bottom:.55rem}
.udd-av{width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.88rem;font-weight:700;color:#fff;box-shadow:0 4px 14px rgba(59,130,246,.3);flex-shrink:0}
.udd-name{font-size:.86rem;font-weight:700;color:var(--t1)}
.udd-email{font-size:.68rem;color:var(--t3);margin-top:.06rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:155px}
.udd-role-badge{display:inline-flex;align-items:center;gap:.3rem;border-radius:999px;padding:.15rem .55rem;font-size:.64rem;font-weight:700}
.udd-last{font-size:.67rem;color:var(--t3);margin-top:.4rem;display:flex;align-items:center;gap:.3rem}
.udd-menu{padding:.35rem 0}
.udd-item{display:flex;align-items:center;gap:.65rem;padding:.6rem 1rem;font-size:.8rem;font-weight:500;color:var(--t2);cursor:pointer;transition:background var(--dur) var(--ease),color var(--dur) var(--ease)}
.udd-item:hover{background:var(--bg-hover);color:var(--t1)}
.udd-item .udd-ico{width:28px;height:28px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.76rem;flex-shrink:0;transition:background var(--dur) var(--ease)}
.udd-item:hover .udd-ico{background:var(--bg-sb-sec)}
.udd-item.danger{color:var(--red)}
.udd-item.danger:hover{background:var(--red-d)}
.udd-item.danger .udd-ico{color:var(--red)}
.udd-sep{height:1px;background:var(--bdr);margin:.25rem 0}

/* ════ LOGOUT MODAL ════ */
.modal-bg{position:fixed;inset:0;z-index:5000;background:rgba(0,0,0,.65);backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;opacity:0;visibility:hidden;transition:all .22s}
.modal-bg.show{opacity:1;visibility:visible}
.modal{background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:18px;padding:2rem 2rem 1.6rem;width:360px;max-width:92vw;box-shadow:0 32px 80px rgba(0,0,0,.5);transform:scale(.92) translateY(10px);transition:transform .25s;text-align:center}
.modal-bg.show .modal{transform:scale(1) translateY(0)}
.modal-ico{width:62px;height:62px;border-radius:18px;margin:0 auto 1.1rem;background:var(--red-d);border:1px solid rgba(239,68,68,.22);display:flex;align-items:center;justify-content:center;font-size:1.5rem;color:var(--red)}
.modal h3{font-size:1.1rem;font-weight:800;letter-spacing:-.03em;color:var(--t1);margin-bottom:.45rem}
.modal p{font-size:.83rem;color:var(--t2);line-height:1.6;margin-bottom:1.4rem}
.modal-user{display:inline-flex;align-items:center;gap:.5rem;background:var(--bg-input);border:1px solid var(--bdr);border-radius:999px;padding:.3rem .8rem .3rem .4rem;font-size:.79rem;font-weight:700;color:var(--t1);margin-bottom:1.2rem}
.modal-user-av{width:24px;height:24px;border-radius:50%;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.6rem;font-weight:700;color:#fff}
.modal-btns{display:flex;gap:.7rem}
.btn-cancel{flex:1;padding:.65rem;border-radius:var(--r-sm);background:var(--bg-input);border:1px solid var(--bdr);color:var(--t2);font-size:.84rem;font-weight:700;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s}
.btn-cancel:hover{background:var(--bg-hover);color:var(--t1)}
.btn-logout{flex:1;padding:.65rem;border-radius:var(--r-sm);background:linear-gradient(135deg,#ef4444,#b91c1c);border:none;color:#fff;font-size:.84rem;font-weight:700;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:.4rem;text-decoration:none;box-shadow:0 4px 18px rgba(239,68,68,.3)}
.btn-logout:hover{transform:translateY(-1px);box-shadow:0 6px 22px rgba(239,68,68,.4)}
.spin-ico{display:none;width:14px;height:14px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .6s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.btn-logout.loading .btn-txt{display:none}
.btn-logout.loading .spin-ico{display:block}

/* ════ MODAL REJET ════ */
.modal-rejet{width:420px;text-align:left}
.modal-rejet h3{text-align:center;margin-bottom:.4rem}
.modal-rejet p{text-align:center;margin-bottom:1rem}
.v-field-m{margin-bottom:1rem}
.v-label-m{display:block;font-size:.75rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--t2);margin-bottom:.4rem}
.v-input-m{width:100%;background:var(--bg-input);border:1px solid var(--bdr);color:var(--t1);border-radius:var(--r-sm);padding:.6rem .85rem;font-size:.84rem;font-family:'Sora',sans-serif;outline:none;transition:border-color .2s}
.v-input-m:focus{border-color:var(--red);box-shadow:0 0 0 3px rgba(239,68,68,.1)}
.btn-rejeter-conf{flex:1;padding:.65rem;border-radius:var(--r-sm);background:linear-gradient(135deg,#ef4444,#b91c1c);border:none;color:#fff;font-size:.84rem;font-weight:700;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:.4rem}
.btn-rejeter-conf:hover{transform:translateY(-1px);box-shadow:0 4px 16px rgba(239,68,68,.4)}

/* ════ PAGE ════ */
.page{flex:1;overflow-y:auto;padding:1.6rem 1.6rem 2.5rem;scroll-behavior:smooth}
.page::-webkit-scrollbar{width:4px}
.pg-head{margin-bottom:1.6rem;animation:fsd .5s var(--ease) both}
.pg-head h1{font-size:clamp(1.3rem,2.4vw,1.65rem);font-weight:800;letter-spacing:-.04em;display:flex;align-items:center;gap:.6rem}
.pg-head p{font-size:.82rem;color:var(--t2);margin-top:.28rem}
.live-badge{display:inline-flex;align-items:center;gap:.32rem;background:var(--green-d);border:1px solid rgba(16,185,129,.24);color:var(--green);border-radius:999px;padding:.18rem .6rem;font-size:.65rem;font-weight:800;letter-spacing:.07em}
.ldot{width:6px;height:6px;border-radius:50%;background:var(--green);animation:ldot 1.5s ease infinite}
@keyframes ldot{0%,100%{opacity:1}50%{opacity:.3}}

/* ════ ALERT VERSEMENTS EN ATTENTE ════ */
.pending-banner{
  background:linear-gradient(135deg, rgba(249,115,22,.12), rgba(249,115,22,.06));
  border:1px solid rgba(249,115,22,.3);
  border-radius:var(--r);padding:1.1rem 1.4rem;
  display:flex;align-items:center;gap:1rem;
  margin-bottom:1.35rem;animation:fsd .4s var(--ease) both;
  cursor:pointer;transition:border-color .2s;
}
.pending-banner:hover{border-color:var(--orange)}
.pb-ico{width:42px;height:42px;border-radius:10px;background:var(--orange-d);color:var(--orange);display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;border:1px solid rgba(249,115,22,.25)}
.pb-title{font-size:.9rem;font-weight:700;color:var(--orange)}
.pb-sub{font-size:.77rem;color:var(--t2);margin-top:.15rem}
.pb-count{margin-left:auto;background:var(--orange);color:#fff;border-radius:999px;font-size:.78rem;font-weight:800;padding:.25rem .75rem;white-space:nowrap;flex-shrink:0}

/* ════ STATS GRID ════ */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:1rem;margin-bottom:1.35rem}
.stat-card{background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);padding:1.25rem 1.35rem;position:relative;overflow:hidden;cursor:default;opacity:0;transform:translateY(20px);transition:opacity .4s var(--ease),transform .4s var(--ease),box-shadow .3s,border-color .3s}
.stat-card.in{opacity:1;transform:translateY(0)}
.stat-card:hover{box-shadow:0 12px 38px rgba(0,0,0,.18);border-color:var(--bdr-md);transform:translateY(-2px)!important}
.sblob{position:absolute;top:-35px;right:-35px;width:110px;height:110px;border-radius:50%;background:var(--ca,var(--blue));opacity:.05;pointer-events:none;transition:opacity .3s}
.stat-card:hover .sblob{opacity:.1}
.stat-card::after{content:'';position:absolute;bottom:0;left:0;right:0;height:2px;background:var(--ca,var(--blue));transform:scaleX(0);transform-origin:left;transition:transform .38s}
.stat-card:hover::after{transform:scaleX(1)}
.stat-top{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:.85rem}
.stat-ico{width:40px;height:40px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:.95rem;flex-shrink:0}
.trend{font-size:.67rem;font-weight:700;padding:.15rem .48rem;border-radius:999px}
.up{background:var(--green-d);color:var(--green)}
.dn{background:var(--red-d);color:var(--red)}
.neu{background:var(--blue-d);color:var(--blue)}
.warn-t{background:var(--orange-d);color:var(--orange)}
.stat-val{font-size:clamp(1.5rem,2.8vw,1.9rem);font-weight:800;font-family:'JetBrains Mono',monospace;line-height:1;letter-spacing:-.04em;color:var(--t1)}
.stat-lbl{font-size:.74rem;color:var(--t2);margin-top:.28rem}
.spark{margin-top:.8rem;height:34px}
.spark svg{width:100%;height:100%;overflow:visible}
.sp{fill:none;stroke:var(--ca,var(--blue));stroke-width:1.8;opacity:.55;stroke-linecap:round;stroke-linejoin:round}
.sf{opacity:.07}

/* ════ VERSEMENTS EN ATTENTE TABLE ════ */
.pending-section{margin-bottom:1.35rem;animation:fu .4s var(--ease) both}
.pending-card{background:var(--bg-card);border:1px solid rgba(249,115,22,.25);border-radius:var(--r);overflow:hidden}
.pending-head{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;padding:.95rem 1.2rem;border-bottom:1px solid rgba(249,115,22,.2);background:rgba(249,115,22,.04)}
.ph-title{display:flex;align-items:center;gap:.5rem;font-size:.87rem;font-weight:700;color:var(--orange)}
.ph-cico{width:28px;height:28px;border-radius:7px;background:var(--orange-d);color:var(--orange);display:flex;align-items:center;justify-content:center;font-size:.76rem}
.pv-item{display:flex;align-items:center;gap:1rem;padding:1rem 1.2rem;border-bottom:1px solid var(--bdr);transition:background .2s;flex-wrap:wrap;gap:.75rem}
.pv-item:last-child{border-bottom:none}
.pv-item:hover{background:var(--bg-hover)}
.pv-av{width:38px;height:38px;border-radius:50%;background:var(--blue-d);color:var(--blue);border:1px solid rgba(59,130,246,.2);display:flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:700;flex-shrink:0}
.pv-info{flex:1;min-width:130px}
.pv-name{font-size:.85rem;font-weight:700;color:var(--t1)}
.pv-sub{font-size:.73rem;color:var(--t2);margin-top:.1rem}
.pv-tel{font-size:.71rem;color:var(--t3);margin-top:.05rem}
.pv-montant{font-family:'JetBrains Mono',monospace;font-weight:700;font-size:.95rem;color:var(--orange);white-space:nowrap}
.pv-mode{font-size:.7rem;color:var(--t3);text-align:right}
.pv-date{font-family:'JetBrains Mono',monospace;font-size:.69rem;color:var(--t3);white-space:nowrap}
.pv-preuve-btn{display:inline-flex;align-items:center;gap:.3rem;padding:.28rem .65rem;background:var(--bg-input);border:1px solid var(--bdr);border-radius:6px;font-size:.71rem;font-weight:600;color:var(--t2);text-decoration:none;cursor:pointer;transition:all .2s;white-space:nowrap}
.pv-preuve-btn:hover{border-color:var(--blue);color:var(--blue)}
.pv-actions{display:flex;gap:.4rem;flex-shrink:0}
.btn-valider{display:inline-flex;align-items:center;gap:.3rem;padding:.42rem .9rem;background:var(--green);border:none;border-radius:7px;color:#fff;font-size:.78rem;font-weight:700;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s;box-shadow:0 3px 12px rgba(16,185,129,.3)}
.btn-valider:hover{background:#059669;transform:translateY(-1px);box-shadow:0 5px 18px rgba(16,185,129,.4)}
.btn-rejeter{display:inline-flex;align-items:center;gap:.3rem;padding:.42rem .9rem;background:var(--red-d);border:1px solid rgba(239,68,68,.25);border-radius:7px;color:var(--red);font-size:.78rem;font-weight:700;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s}
.btn-rejeter:hover{background:var(--red);color:#fff;border-color:var(--red)}
.pv-ref{display:inline-flex;align-items:center;gap:.3rem;background:var(--bg-input);border-radius:5px;padding:.15rem .45rem;font-size:.69rem;font-family:'JetBrains Mono',monospace;color:var(--t2)}
.empty-pending{padding:2.5rem;text-align:center;color:var(--t3);font-size:.85rem}
.empty-pending i{display:block;font-size:1.6rem;margin-bottom:.6rem;color:var(--green);opacity:.5}

/* ════ CONTENT GRID ════ */
.cg{display:grid;grid-template-columns:1fr 330px;gap:1.1rem;margin-bottom:1.1rem}
@media(max-width:1080px){.cg{grid-template-columns:1fr}}
.dash-card{background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);overflow:hidden;animation:fu .45s var(--ease) both}
.ch{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;padding:.95rem 1.2rem;border-bottom:1px solid var(--bdr)}
.ct{display:flex;align-items:center;gap:.5rem;font-size:.84rem;font-weight:700;color:var(--t1)}
.cico{width:28px;height:28px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.76rem}
.chart-tgl{display:flex;gap:.32rem}
.tgl{border:1px solid var(--bdr);background:none;border-radius:6px;padding:.22rem .6rem;font-size:.7rem;font-weight:700;color:var(--t2);cursor:pointer;transition:all .2s}
.tgl.on{background:var(--blue);color:#fff;border-color:var(--blue)}
.tgl:not(.on):hover{background:var(--bg-hover);color:var(--t1)}
.act-feed{padding:0}
.act-item{display:flex;align-items:flex-start;gap:.8rem;padding:.8rem 1.2rem;border-bottom:1px solid var(--bdr);transition:background .2s;opacity:0;transform:translateX(-8px)}
.act-item.in{opacity:1;transform:translateX(0);transition:opacity .32s var(--ease),transform .32s var(--ease),background .2s}
.act-item:last-child{border-bottom:none}
.act-item:hover{background:var(--bg-hover)}
.act-col{display:flex;flex-direction:column;align-items:center;flex-shrink:0}
.act-dot{width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.72rem;flex-shrink:0}
.act-line{width:1px;flex:1;min-height:10px;background:var(--bdr);margin-top:2px}
.act-item:last-child .act-line{display:none}
.act-body{flex:1;min-width:0}
.act-main{font-size:.8rem;color:var(--t1);font-weight:500;line-height:1.4}
.act-main b{font-weight:700}
.act-meta{display:flex;flex-direction:column;align-items:flex-end;gap:.15rem;flex-shrink:0}
.act-amt{font-family:'JetBrains Mono',monospace;font-size:.76rem;font-weight:700;color:var(--green);white-space:nowrap}
.act-time{font-size:.67rem;color:var(--t3);font-family:'JetBrains Mono',monospace}
.kpi-block{padding:1rem 1.2rem;display:flex;flex-direction:column;gap:.9rem}
.kpi-row .kpi-head{display:flex;justify-content:space-between;margin-bottom:.32rem}
.kpi-row .kpi-head span{font-size:.74rem;color:var(--t2)}
.kpi-row .kpi-head b{font-family:'JetBrains Mono',monospace;font-size:.76rem;font-weight:700;color:var(--t1)}
.kpi-track{height:5px;background:var(--bdr);border-radius:999px;overflow:hidden}
.kpi-bar{height:100%;width:0;border-radius:999px;transition:width 1s var(--ease)}
.tour-item{display:flex;align-items:center;gap:.78rem;padding:.78rem 1.2rem;border-bottom:1px solid var(--bdr);transition:background .2s;opacity:0;transform:translateX(-7px)}
.tour-item.in{opacity:1;transform:translateX(0);transition:opacity .3s var(--ease),transform .3s var(--ease),background .2s}
.tour-item:last-child{border-bottom:none}
.tour-item:hover{background:var(--bg-hover)}
.t-av{width:33px;height:33px;border-radius:50%;background:var(--blue-d);border:1px solid rgba(59,130,246,.22);color:var(--blue);display:flex;align-items:center;justify-content:center;font-size:.68rem;font-weight:700;flex-shrink:0}
.t-name{font-size:.81rem;font-weight:700;color:var(--t1)}
.t-sub{font-size:.7rem;color:var(--t2)}
.t-date{margin-left:auto;font-family:'JetBrains Mono',monospace;font-size:.68rem;font-weight:700;background:var(--gold-d);color:var(--gold);border-radius:6px;padding:.16rem .5rem;white-space:nowrap}
.empty-msg{padding:2.5rem;text-align:center;color:var(--t3);font-size:.82rem}
.empty-msg i{display:block;font-size:1.4rem;margin-bottom:.5rem}

/* ════ TABLE ════ */
.tbl-card{grid-column:1/-1}
.tbl-bar{display:flex;align-items:center;gap:.65rem;flex-wrap:wrap}
.tbl-search{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t1);border-radius:var(--r-sm);padding:.37rem .78rem;font-size:.78rem;outline:none;font-family:'Sora',sans-serif;width:185px;transition:border-color .2s}
.tbl-search:focus{border-color:var(--blue)}
.tbl-sel{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t2);border-radius:var(--r-sm);padding:.37rem .7rem;font-size:.74rem;outline:none;font-family:'Sora',sans-serif;cursor:pointer}
.btn-s{display:inline-flex;align-items:center;gap:.32rem;background:var(--blue);color:#fff;border:none;border-radius:var(--r-sm);padding:.37rem .85rem;font-size:.76rem;font-weight:700;cursor:pointer;font-family:'Sora',sans-serif;text-decoration:none;transition:all .2s}
.btn-s:hover{background:#2563eb;transform:translateY(-1px);box-shadow:0 4px 16px rgba(59,130,246,.35);color:#fff}
.dtbl{width:100%;border-collapse:collapse;font-size:.8rem}
.dtbl thead tr{background:rgba(255,255,255,.025)}
[data-theme="light"] .dtbl thead tr{background:rgba(0,0,0,.025)}
.dtbl th{padding:.68rem 1.05rem;text-align:left;color:var(--t3);font-weight:700;font-size:.67rem;letter-spacing:.08em;text-transform:uppercase;border-bottom:1px solid var(--bdr);white-space:nowrap}
.dtbl td{padding:.8rem 1.05rem;border-bottom:1px solid rgba(255,255,255,.033);color:var(--t1);vertical-align:middle}
[data-theme="light"] .dtbl td{border-bottom-color:rgba(0,0,0,.04)}
.dtbl tbody tr{opacity:0;transform:translateX(-5px);transition:opacity .3s var(--ease),transform .3s var(--ease),background .2s}
.dtbl tbody tr.in{opacity:1;transform:translateX(0)}
.dtbl tbody tr:hover{background:var(--bg-hover)}
.dtbl tbody tr:last-child td{border-bottom:none}
.mono{font-family:'JetBrains Mono',monospace;font-size:.75rem}
.amt{font-family:'JetBrains Mono',monospace;font-weight:700;color:var(--green)}
.mc{display:flex;align-items:center;gap:.55rem}
.m-av{width:27px;height:27px;border-radius:50%;background:var(--blue-d);color:var(--blue);display:flex;align-items:center;justify-content:center;font-size:.63rem;font-weight:700;flex-shrink:0}
.bdg{display:inline-flex;align-items:center;gap:.26rem;padding:.16rem .54rem;border-radius:999px;font-size:.67rem;font-weight:700;letter-spacing:.03em}
.bdg-dot{width:5px;height:5px;border-radius:50%;background:currentColor;animation:blink 1.6s ease infinite}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.3}}
.payee{background:var(--green-d);color:var(--green)}
.retard{background:var(--red-d);color:var(--red)}
.en_attente{background:var(--orange-d);color:var(--orange)}
.pg-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.45rem;padding:.75rem 1.05rem;border-top:1px solid var(--bdr);font-size:.73rem;color:var(--t2)}
.pg-btns{display:flex;gap:.3rem}
.pg-btn{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t2);border-radius:6px;padding:.22rem .58rem;font-size:.71rem;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s}
.pg-btn:hover,.pg-btn.on{background:var(--blue);color:#fff;border-color:var(--blue)}
.pg-btn:disabled{opacity:.3;cursor:not-allowed}

/* ════ TOAST ════ */
#toast-container{position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;display:flex;flex-direction:column;gap:.5rem}
.toast-msg{display:flex;align-items:center;gap:.75rem;padding:.85rem 1.25rem;background:var(--bg-card);border:1px solid var(--bdr-md);color:var(--t1);border-radius:12px;font-size:.88rem;box-shadow:0 8px 32px rgba(0,0,0,.3);min-width:280px;animation:toastIn .35s cubic-bezier(.34,1.56,.64,1) both}
.toast-msg.success{border-left:4px solid var(--green)}
.toast-msg.error  {border-left:4px solid var(--red)}
.toast-msg.out{animation:toastOut .3s ease forwards}
@keyframes toastIn {from{opacity:0;transform:translateX(30px) scale(.9)}to{opacity:1;transform:none}}
@keyframes toastOut{to{opacity:0;transform:translateX(30px)}}

/* ════ MOBILE ════ */
.sb-overlay{display:none;position:fixed;inset:0;z-index:150;background:rgba(0,0,0,.55);backdrop-filter:blur(3px)}
.sb-overlay.show{display:block}

/* ════ LOADER ════ */
#loader{position:fixed;inset:0;z-index:9999;background:var(--bg);display:flex;align-items:center;justify-content:center;transition:opacity .4s,visibility .4s}
#loader.out{opacity:0;visibility:hidden;pointer-events:none}
.lr{width:46px;height:46px;border:3px solid var(--bdr);border-top-color:var(--gold);border-radius:50%;animation:spin .7s linear infinite}

/* ════ KEYFRAMES ════ */
@keyframes fsd{from{opacity:0;transform:translateY(-12px)}to{opacity:1;transform:translateY(0)}}
@keyframes fu {from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}

/* ════ RESPONSIVE ════ */
@media(max-width:900px){
  .sidebar{position:fixed;left:0;top:0;transform:translateX(-100%)}
  .sidebar.mob-open{transform:translateX(0)}
  .tp-burger{display:flex}
  .tp-search{max-width:190px}
  .page{padding:1.1rem .9rem 2rem}
}
@media(max-width:600px){
  .stats-grid{grid-template-columns:1fr 1fr}
  .tp-search{display:none}
  .dtbl th:nth-child(2),.dtbl td:nth-child(2){display:none}
  .pv-item{flex-wrap:wrap}
}
@media(max-width:380px){.stats-grid{grid-template-columns:1fr}}
</style>
</head>
<body>

<!-- ══ MODAL DÉCONNEXION ══════════════════════════════════════ -->
<div class="modal-bg" id="logoutModal" role="dialog" aria-modal="true">
  <div class="modal">
    <div class="modal-ico"><i class="fas fa-right-from-bracket"></i></div>
    <h3>Se déconnecter ?</h3>
    <p>Vous allez quitter votre session.<br>Toutes vos modifications non sauvegardées seront perdues.</p>
    <div class="modal-user">
      <div class="modal-user-av"><?=h($userInit)?></div>
      <span><?=h($userName.' '.$userNom)?></span>
    </div>
    <div class="modal-btns">
      <button class="btn-cancel" id="cancelLogout"><i class="fas fa-xmark" style="margin-right:.35rem"></i>Annuler</button>
      <a href="<?=h($logoutUrl)?>" class="btn-logout" id="confirmLogout">
        <span class="btn-txt"><i class="fas fa-right-from-bracket"></i> Déconnecter</span>
        <span class="spin-ico"></span>
      </a>
    </div>
  </div>
</div>

<!-- ══ MODAL REJET ═════════════════════════════════════════════ -->
<div class="modal-bg" id="rejetModal" role="dialog" aria-modal="true">
  <div class="modal modal-rejet">
    <div class="modal-ico" style="background:var(--red-d);color:var(--red)"><i class="fas fa-ban"></i></div>
    <h3>Rejeter le versement</h3>
    <p style="margin-bottom:.7rem">Un motif sera envoyé au membre par notification.</p>
    <form method="POST" id="rejetForm">
      <input type="hidden" name="action" value="rejeter">
      <input type="hidden" name="cotis_id" id="rejetCotisId" value="">
      <div class="v-field-m">
        <label class="v-label-m">Motif du rejet (optionnel)</label>
        <input type="text" name="motif" id="rejetMotif" class="v-input-m"
               placeholder="Ex: Preuve illisible, montant incorrect…">
      </div>
      <div class="modal-btns">
        <button type="button" class="btn-cancel" id="cancelRejet"><i class="fas fa-xmark" style="margin-right:.3rem"></i>Annuler</button>
        <button type="submit" class="btn-rejeter-conf"><i class="fas fa-ban"></i> Confirmer le rejet</button>
      </div>
    </form>
  </div>
</div>

<div id="loader"><div class="lr"></div></div>
<div class="sb-overlay" id="sbo" onclick="closeSb()"></div>
<div id="toast-container"></div>

<?php if ($flash): ?>
<div id="php-flash" data-type="<?= $flash['type'] ?>" data-text="<?= h($flash['text']) ?>"></div>
<?php endif; ?>

<div class="shell">

<!-- ══ SIDEBAR ════════════════════════════════════════════════ -->
<aside class="sidebar" id="sb">
  <a href="index.php" class="sb-brand">
    <div class="sb-logo">🪙</div>
    <div class="sb-name"><strong>TontineApp</strong><span>Cameroun</span></div>
  </a>
  <button class="sb-toggle" id="sbToggle" title="Réduire"><i class="fas fa-chevron-left"></i></button>

  <div class="sb-body">
    <div class="sb-sep">Principal</div>
    <a href="index.php"       class="nav-link on"  data-tip="Dashboard">
      <div class="ni"><i class="fas fa-chart-pie"></i></div><span class="nav-lbl">Tableau de bord</span>
    </a>
    <a href="membres.php"     class="nav-link"     data-tip="Membres">
      <div class="ni"><i class="fas fa-users"></i></div><span class="nav-lbl">Membres</span>
    </a>
    <a href="tontines.php"    class="nav-link"     data-tip="Tontines">
      <div class="ni"><i class="fas fa-piggy-bank"></i></div><span class="nav-lbl">Tontines</span>
    </a>
    <a href="cotisations.php" class="nav-link"     data-tip="Cotisations">
      <div class="ni"><i class="fas fa-coins"></i></div><span class="nav-lbl">Cotisations</span>
    </a>
    <a href="tours.php"       class="nav-link"     data-tip="Tours">
      <div class="ni"><i class="fas fa-rotate"></i></div><span class="nav-lbl">Tours</span>
    </a>

    <div class="sb-sep">Gestion</div>

<a href="versements.php" class="nav-link" data-tip="Versements">
  <div class="ni"><i class="fas fa-money-bill-transfer"></i></div>
  <span class="nav-lbl">Versements</span>
  <?php if ($stats['en_attente'] > 0): ?>
  <span class="nb orange"><?= $stats['en_attente'] ?></span>
  <?php endif; ?>
</a>

<a href="#sec-attente" class="nav-link warn" data-tip="À valider" onclick="scrollToAttente()">
  <div class="ni"><i class="fas fa-hourglass-half"></i></div>
  <span class="nav-lbl">Versements en attente</span>
  <?php if ($stats['en_attente'] > 0): ?>
  <span class="nb orange"><?= $stats['en_attente'] ?></span>
  <?php endif; ?>
</a>
<a href="notifications.php" class="nav-link" data-tip="Notifications">
  ...
    <a href="notifications.php" class="nav-link" data-tip="Notifications">
      <div class="ni"><i class="fas fa-bell"></i></div><span class="nav-lbl">Notifications</span>
      <?php if($nbNotifs>0):?><span class="nb"><?=$nbNotifs?></span><?php endif?>
    </a>
    <a href="rapports.php"      class="nav-link" data-tip="Rapports">
      <div class="ni"><i class="fas fa-file-chart-column"></i></div><span class="nav-lbl">Rapports</span>
    </a>

    <?php if($isAdmin):?>
    <div class="sb-sep">Administration</div>
    <a href="users.php"    class="nav-link adm" data-tip="Utilisateurs">
      <div class="ni"><i class="fas fa-users-cog"></i></div><span class="nav-lbl">Utilisateurs</span>
    </a>
    <a href="settings.php" class="nav-link adm" data-tip="Paramètres">
      <div class="ni"><i class="fas fa-sliders"></i></div><span class="nav-lbl">Paramètres</span>
    </a>
    <?php endif?>

    <div class="sb-sep">Compte</div>
    <button class="nav-link logout-sb" data-tip="Déconnecter" onclick="openLogoutModal()" style="width:100%;background:none;border:none;cursor:pointer;text-align:left">
      <div class="ni"><i class="fas fa-right-from-bracket"></i></div><span class="nav-lbl">Déconnexion</span>
    </button>
  </div>

  <div class="sb-foot">
    <div class="sb-av"><?=h($userInit)?></div>
    <div class="sb-pi"><div class="sb-pn"><?=h($userName)?></div><div class="sb-pr"><?=$userRole?></div></div>
  </div>
</aside>

<!-- ══ MAIN ══════════════════════════════════════════════════ -->
<div class="main">
  <header class="topbar">
    <button class="tp-burger" id="burger" onclick="openSb()"><i class="fas fa-bars"></i></button>
    <nav class="breadcrumb">
      TontineApp <span class="sep">/</span> <span class="cur">Tableau de bord</span>
    </nav>
    <div class="tp-search">
      <i class="fas fa-search si"></i>
      <input type="text" placeholder="Rechercher…">
    </div>
    <div class="tp-right">
      <button class="icon-btn" title="Notifications" onclick="location.href='notifications.php'">
        <i class="fas fa-bell"></i>
        <?php if($nbNotifs>0):?><span class="ndot"></span><?php endif?>
      </button>
      <button class="icon-btn" id="themeBtn" title="Thème"><i class="fas fa-moon" id="themeIco"></i></button>
      <div class="lang-wrap">
        <button class="lang-btn" id="langBtn">
          <span id="cFlag">🇫🇷</span><span id="cCode">FR</span>
          <i class="fas fa-chevron-down" style="font-size:.52rem;opacity:.5"></i>
        </button>
        <div class="lang-dd" id="langDd">
          <div class="lang-opt on" data-l="fr">🇫🇷 Français</div>
          <div class="lang-opt"    data-l="en">🇬🇧 English</div>
          <div class="lang-opt"    data-l="es">🇪🇸 Español</div>
        </div>
      </div>
      <div class="user-wrap" id="userWrap">
        <div class="user-chip" id="userChip">
          <div class="chip-av"><?=h($userInit)?></div>
          <span class="chip-name"><?=h($userName)?></span>
          <i class="fas fa-chevron-down chip-caret"></i>
        </div>
        <div class="user-dd" id="userDd">
          <div class="udd-head">
            <div class="udd-av-wrap">
              <div class="udd-av"><?=h($userInit)?></div>
              <div><div class="udd-name"><?=h($userName.' '.$userNom)?></div><div class="udd-email"><?=h($userEmail)?></div></div>
            </div>
            <span class="udd-role-badge" style="background:var(--purple-d);color:var(--purple)">
              <i class="fas fa-shield-halved"></i> <?=$userRole?>
            </span>
            <div class="udd-last"><i class="fas fa-clock" style="font-size:.6rem"></i> Connexion le <?=h($lastLogin)?></div>
          </div>
          <div class="udd-menu">
            <a href="profil.php" class="udd-item"><div class="udd-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-user-circle"></i></div><span>Mon profil</span></a>
            <a href="settings.php" class="udd-item"><div class="udd-ico" style="background:var(--purple-d);color:var(--purple)"><i class="fas fa-sliders"></i></div><span>Paramètres</span></a>
            <div class="udd-sep"></div>
            <button class="udd-item danger" onclick="openLogoutModal()" style="width:100%;background:none;border:none;cursor:pointer;text-align:left">
              <div class="udd-ico"><i class="fas fa-right-from-bracket"></i></div><span>Se déconnecter</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </header>

  <!-- ══ PAGE ════════════════════════════════════════════════ -->
  <main class="page" id="page">

    <div class="pg-head">
      <h1>Tableau de bord <span class="live-badge"><span class="ldot"></span>LIVE</span></h1>
      <p>Vue d'ensemble — <?=date('d M Y')?></p>
    </div>

    <!-- ── Alerte versements en attente ───────────────────── -->
    <?php if ($stats['en_attente'] > 0): ?>
    <div class="pending-banner" onclick="scrollToAttente()">
      <div class="pb-ico"><i class="fas fa-hourglass-half"></i></div>
      <div>
        <div class="pb-title">Versements en attente de validation</div>
        <div class="pb-sub">
          <?= $stats['en_attente'] ?> versement<?= $stats['en_attente'] > 1 ? 's' : '' ?> soumis par des membres nécessite<?= $stats['en_attente'] > 1 ? 'nt' : '' ?> votre approbation. Cliquez pour traiter.
        </div>
      </div>
      <span class="pb-count"><?= $stats['en_attente'] ?> en attente</span>
    </div>
    <?php endif; ?>

    <!-- ── Stats ──────────────────────────────────────────── -->
    <div class="stats-grid">
      <div class="stat-card" style="--ca:var(--blue);animation-delay:.05s">
        <div class="sblob"></div>
        <div class="stat-top"><div class="stat-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-users"></i></div><span class="trend up">↑ actif</span></div>
        <div class="stat-val" data-count="<?=$stats['membres']?>">0</div>
        <div class="stat-lbl">Membres actifs</div>
        <div class="spark"><svg viewBox="0 0 100 34" preserveAspectRatio="none">
          <polyline class="sf" fill="var(--blue)" points="0,34 10,26 28,28 45,18 60,20 75,10 90,13 100,5 100,34"/>
          <polyline class="sp" points="0,26 10,26 28,28 45,18 60,20 75,10 90,13 100,5"/>
        </svg></div>
      </div>
      <div class="stat-card" style="--ca:var(--green);animation-delay:.1s">
        <div class="sblob"></div>
        <div class="stat-top"><div class="stat-ico" style="background:var(--green-d);color:var(--green)"><i class="fas fa-piggy-bank"></i></div><span class="trend up">↑ live</span></div>
        <div class="stat-val" data-count="<?=$stats['tontines']?>">0</div>
        <div class="stat-lbl">Tontines actives</div>
        <div class="spark"><svg viewBox="0 0 100 34" preserveAspectRatio="none">
          <polyline class="sf" fill="var(--green)" points="0,34 12,24 30,26 50,16 68,18 82,8 100,3 100,34"/>
          <polyline class="sp" style="stroke:var(--green)" points="0,24 12,24 30,26 50,16 68,18 82,8 100,3"/>
        </svg></div>
      </div>
      <div class="stat-card" style="--ca:var(--gold);animation-delay:.15s">
        <div class="sblob"></div>
        <div class="stat-top"><div class="stat-ico" style="background:var(--gold-d);color:var(--gold)"><i class="fas fa-coins"></i></div><span class="trend neu">FCFA</span></div>
        <div class="stat-val" data-count="<?=$stats['cotisations']?>" data-suf=" F">0</div>
        <div class="stat-lbl">Total collecté</div>
        <div class="spark"><svg viewBox="0 0 100 34" preserveAspectRatio="none">
          <polyline class="sf" fill="var(--gold)" points="0,34 8,30 22,22 38,24 55,12 70,14 88,6 100,9 100,34"/>
          <polyline class="sp" style="stroke:var(--gold)" points="0,30 8,30 22,22 38,24 55,12 70,14 88,6 100,9"/>
        </svg></div>
      </div>
      <div class="stat-card" style="--ca:var(--orange);animation-delay:.2s">
        <div class="sblob"></div>
        <div class="stat-top"><div class="stat-ico" style="background:var(--orange-d);color:var(--orange)"><i class="fas fa-hourglass-half"></i></div>
        <?php if($stats['en_attente']>0):?><span class="trend warn-t">⏳ à valider</span><?php endif?>
        </div>
        <div class="stat-val" data-count="<?=$stats['en_attente']?>">0</div>
        <div class="stat-lbl">Versements en attente</div>
        <div class="spark"><svg viewBox="0 0 100 34" preserveAspectRatio="none">
          <polyline class="sf" fill="var(--orange)" points="0,34 10,28 25,22 40,26 55,16 70,20 85,12 100,8 100,34"/>
          <polyline class="sp" style="stroke:var(--orange)" points="0,28 10,28 25,22 40,26 55,16 70,20 85,12 100,8"/>
        </svg></div>
      </div>
      <div class="stat-card" style="--ca:var(--red);animation-delay:.25s">
        <div class="sblob"></div>
        <div class="stat-top"><div class="stat-ico" style="background:var(--red-d);color:var(--red)"><i class="fas fa-triangle-exclamation"></i></div>
        <?php if($stats['retards']>0):?><span class="trend dn">⚠ retard</span><?php endif?>
        </div>
        <div class="stat-val" data-count="<?=$stats['retards']?>">0</div>
        <div class="stat-lbl">Paiements en retard</div>
        <div class="spark"><svg viewBox="0 0 100 34" preserveAspectRatio="none">
          <polyline class="sf" fill="var(--red)" points="0,34 14,28 30,30 46,20 62,26 78,16 92,22 100,14 100,34"/>
          <polyline class="sp" style="stroke:var(--red)" points="0,28 14,28 30,30 46,20 62,26 78,16 92,22 100,14"/>
        </svg></div>
      </div>
    </div>

    <!-- ── SECTION VERSEMENTS EN ATTENTE ──────────────────── -->
    <div class="pending-section" id="sec-attente">
      <div class="pending-card">
        <div class="pending-head">
          <div class="ph-title">
            <div class="ph-cico"><i class="fas fa-hourglass-half"></i></div>
            Versements à valider
            <?php if (!empty($versementsAttenteRows)): ?>
            <span style="background:var(--orange);color:#fff;border-radius:999px;font-size:.65rem;font-weight:700;padding:.1rem .5rem;margin-left:.4rem">
              <?= count($versementsAttenteRows) ?>
            </span>
            <?php endif; ?>
          </div>
          <?php if (!empty($versementsAttenteRows)): ?>
          <div style="font-size:.74rem;color:var(--t3)">
            <i class="fas fa-info-circle" style="margin-right:.3rem"></i>
            Vérifiez la preuve avant de valider.
          </div>
          <?php endif; ?>
        </div>

        <?php if (empty($versementsAttenteRows)): ?>
        <div class="empty-pending">
          <i class="fas fa-check-circle"></i>
          Aucun versement en attente — tout est à jour !
        </div>
        <?php else: ?>
        <?php foreach ($versementsAttenteRows as $idx => $v):
          $ini   = strtoupper(substr($v['prenom'],0,1).substr($v['nom'],0,1));
          $modes = ['especes'=>'💵 Espèces','orange_money'=>'🟠 Orange Money','mtn_money'=>'🟡 MTN Money','virement'=>'🏦 Virement'];
          $modeLabel = $modes[$v['type_paiement']] ?? $v['type_paiement'];
        ?>
        <div class="pv-item" style="animation:slideIn .3s ease <?= $idx*.05 ?>s both">
          <div class="pv-av"><?= $ini ?></div>
          <div class="pv-info">
            <div class="pv-name"><?= h($v['prenom']) ?> <?= h($v['nom']) ?></div>
            <div class="pv-sub">Tontine : <?= h($v['tontine_nom']) ?></div>
            <?php if ($v['telephone']): ?>
            <div class="pv-tel"><i class="fas fa-phone" style="font-size:.62rem;opacity:.6;margin-right:.25rem"></i><?= h($v['telephone']) ?></div>
            <?php endif; ?>
          </div>
          <div>
            <div class="pv-montant"><?= number_format($v['montant'],0,',',' ') ?> FCFA</div>
            <div class="pv-mode"><?= $modeLabel ?></div>
            <?php if ($v['reference_paiement']): ?>
            <div style="margin-top:.2rem"><span class="pv-ref"><i class="fas fa-hashtag" style="font-size:.6rem;opacity:.6"></i><?= h($v['reference_paiement']) ?></span></div>
            <?php endif; ?>
          </div>
          <div class="pv-date">
            <i class="fas fa-calendar" style="opacity:.5;margin-right:.2rem"></i>
            <?= date('d/m/Y H:i', strtotime($v['date_paiement'])) ?>
          </div>
          <?php if ($v['preuve_paiement']): ?>
          <a href="<?= h($v['preuve_paiement']) ?>" target="_blank" class="pv-preuve-btn">
            <i class="fas fa-eye"></i> Voir preuve
          </a>
          <?php else: ?>
          <span class="pv-preuve-btn" style="opacity:.4;cursor:default">Espèces</span>
          <?php endif; ?>
          <div class="pv-actions">
            <form method="POST" style="display:inline" onsubmit="return confirm('Valider ce versement de <?= number_format($v['montant'],0,',',' ') ?> FCFA ?')">
              <input type="hidden" name="action"   value="valider">
              <input type="hidden" name="cotis_id" value="<?= $v['id'] ?>">
              <button type="submit" class="btn-valider">
                <i class="fas fa-check"></i> Valider
              </button>
            </form>
            <button type="button" class="btn-rejeter" onclick="openRejetModal(<?= $v['id'] ?>)">
              <i class="fas fa-ban"></i> Rejeter
            </button>
          </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- ── Graphique + prochains tours ────────────────────── -->
    <div class="cg">
      <div class="dash-card" style="animation-delay:.28s">
        <div class="ch">
          <div class="ct"><div class="cico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-chart-bar"></i></div><span>Cotisations validées — 6 mois</span></div>
          <div class="chart-tgl" id="chartTgl">
            <button class="tgl on" data-t="bar">Bar</button>
            <button class="tgl"    data-t="line">Line</button>
            <button class="tgl"    data-t="doughnut">Donut</button>
          </div>
        </div>
        <div style="padding:1rem 1.2rem"><div style="position:relative;height:230px"><canvas id="mainChart"></canvas></div></div>
      </div>

      <div class="dash-card" style="animation-delay:.32s">
        <div class="ch"><div class="ct"><div class="cico" style="background:var(--gold-d);color:var(--gold)"><i class="fas fa-calendar-alt"></i></div><span>Prochains tours</span></div></div>
        <?php if(empty($tourRows)):?>
          <div class="empty-msg"><i class="fas fa-calendar-times"></i>Aucun tour planifié</div>
        <?php else: foreach($tourRows as $i=>$t):
          $ini=strtoupper(substr($t['prenom'],0,1).substr($t['nom'],0,1));?>
          <div class="tour-item" style="transition-delay:<?=$i*.06?>s">
            <div class="t-av"><?=$ini?></div>
            <div><div class="t-name"><?=h($t['prenom']).' '.h($t['nom'])?></div><div class="t-sub"><?=h($t['tontine_nom'])?></div></div>
            <span class="t-date"><?=$t['date_prevue']?date('d/m/Y',strtotime($t['date_prevue'])):'—'?></span>
          </div>
        <?php endforeach;endif?>
      </div>

      <div class="dash-card" style="animation-delay:.36s">
        <div class="ch"><div class="ct"><div class="cico" style="background:var(--cyan-d);color:var(--cyan)"><i class="fas fa-bolt"></i></div><span>Activité récente</span></div></div>
        <div class="act-feed">
        <?php if(empty($activityRows)):?>
          <div class="empty-msg"><i class="fas fa-inbox"></i>Aucune activité</div>
        <?php else: foreach($activityRows as $i=>$a):
          $sc=$a['statut']==='payee'?'var(--green)':($a['statut']==='en_attente'?'var(--orange)':($a['statut']==='retard'?'var(--red)':'var(--gold)'));
          $sb2=$a['statut']==='payee'?'var(--green-d)':($a['statut']==='en_attente'?'var(--orange-d)':($a['statut']==='retard'?'var(--red-d)':'var(--gold-d)'));
          $ic=$a['statut']==='payee'?'fa-check':($a['statut']==='en_attente'?'fa-hourglass-half':($a['statut']==='retard'?'fa-clock':'fa-hourglass-half'));
          $dt=$a['date_evt']?date('d/m H:i',strtotime($a['date_evt'])):'—';?>
          <div class="act-item" style="transition-delay:<?=$i*.05?>s">
            <div class="act-col">
              <div class="act-dot" style="background:<?=$sb2?>;color:<?=$sc?>"><i class="fas <?=$ic?>"></i></div>
              <div class="act-line"></div>
            </div>
            <div class="act-body">
              <div class="act-main"><b><?=h($a['acteur'])?></b> — <?=h($a['cible'])?></div>
              <div style="margin-top:.12rem">
                <span class="bdg <?=h($a['statut'])?>"><span class="bdg-dot"></span><?=ucfirst(h($a['statut']))?></span>
              </div>
            </div>
            <div class="act-meta">
              <span class="act-amt"><?=fmt($a['valeur'])?></span>
              <span class="act-time"><?=$dt?></span>
            </div>
          </div>
        <?php endforeach;endif?>
        </div>
      </div>

      <div class="dash-card" style="animation-delay:.4s">
        <div class="ch"><div class="ct"><div class="cico" style="background:var(--purple-d);color:var(--purple)"><i class="fas fa-gauge-high"></i></div><span>Indicateurs clés</span></div></div>
        <div class="kpi-block">
          <?php
          $total_traite = $stats['cotisations'] + $stats['retards'] * 5000;
          $tr = $total_traite > 0 ? min(100, round($stats['cotisations'] / $total_traite * 100)) : 100;
          $ma = min(100, round($stats['membres'] / max(1, $stats['membres'] + 2) * 100));
          $rl = min(100, round($stats['retards'] * 10));
          $kpis=[
            ['lbl'=>'Taux de recouvrement','val'=>$tr.'%','pct'=>$tr,'c'=>'var(--green)'],
            ['lbl'=>'Membres actifs / total','val'=>$stats['membres'].' / '.($stats['membres']+2),'pct'=>$ma,'c'=>'var(--blue)'],
            ['lbl'=>'Taux de retard','val'=>$rl.'%','pct'=>$rl,'c'=>'var(--red)'],
          ];
          foreach($kpis as $k):?>
          <div class="kpi-row">
            <div class="kpi-head"><span><?=h($k['lbl'])?></span><b><?=h($k['val'])?></b></div>
            <div class="kpi-track"><div class="kpi-bar" style="background:<?=$k['c']?>" data-pct="<?=$k['pct']?>"></div></div>
          </div>
          <?php endforeach?>
        </div>
      </div>
    </div>

    <!-- ── Table cotisations ──────────────────────────────── -->
    <div class="dash-card tbl-card" style="animation-delay:.44s;margin-bottom:.5rem">
      <div class="ch">
        <div class="ct"><div class="cico" style="background:var(--green-d);color:var(--green)"><i class="fas fa-list-check"></i></div><span>Toutes les cotisations</span></div>
        <div class="tbl-bar">
          <input class="tbl-search" id="tblQ" type="text" placeholder="Filtrer…">
          <select class="tbl-sel" id="tblS">
            <option value="">Tous</option>
            <option value="payee">Validée</option>
            <option value="en_attente">En attente</option>
            <option value="retard">Retard</option>
          </select>
          <a href="cotisations.php" class="btn-s"><i class="fas fa-arrow-right" style="font-size:.65rem"></i>Voir tout</a>
        </div>
      </div>
      <div style="overflow-x:auto">
        <table class="dtbl">
          <thead>
            <tr><th>Membre</th><th>Tontine</th><th>Montant</th><th>Date</th><th>Statut</th></tr>
          </thead>
          <tbody id="cotisBody">
          <?php foreach($cotisRows as $c):
            $i2=strtoupper(substr($c['prenom'],0,1).substr($c['nom'],0,1));
            $labelSt = $c['statut']==='payee' ? 'Validée' : ($c['statut']==='en_attente' ? 'En attente' : ucfirst($c['statut']));
          ?>
            <tr data-search="<?=strtolower(h($c['prenom']).' '.h($c['nom']).' '.h($c['tontine_nom']))?>" data-st="<?=h($c['statut'])?>">
              <td><div class="mc"><div class="m-av"><?=$i2?></div><?=h($c['prenom']).' '.h($c['nom'])?></div></td>
              <td style="color:var(--t2)"><?=h($c['tontine_nom'])?></td>
              <td class="amt"><?=fmt($c['montant'])?></td>
              <td class="mono"><?=date('d/m/Y',strtotime($c['date_paiement']))?></td>
              <td><span class="bdg <?=h($c['statut'])?>"><span class="bdg-dot"></span><?=$labelSt?></span></td>
            </tr>
          <?php endforeach?>
          </tbody>
        </table>
      </div>
      <div class="pg-bar"><span id="pgInfo"></span><div class="pg-btns" id="pgBtns"></div></div>
    </div>

  </main><!-- /.page -->
</div><!-- /.main -->
</div><!-- /.shell -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<style>@keyframes slideIn{from{opacity:0;transform:translateX(-10px)}to{opacity:1;transform:none}}</style>
<script>
/* ══ THÈME & LANG ══════════════════════════════════════════ */
let lang =localStorage.getItem('tl')||'fr';
let theme=localStorage.getItem('tt')||'dark';
const LM={fr:{f:'🇫🇷',c:'FR'},en:{f:'🇬🇧',c:'EN'},es:{f:'🇪🇸',c:'ES'}};

function applyTheme(th){
  theme=th;localStorage.setItem('tt',th);
  document.documentElement.setAttribute('data-theme',th);
  document.getElementById('themeIco').className=th==='dark'?'fas fa-moon':'fas fa-sun';
  if(myChart)buildChart(activeType);
}
function applyLang(l){
  lang=l;localStorage.setItem('tl',l);
  const m=LM[l];
  document.getElementById('cFlag').textContent=m.f;
  document.getElementById('cCode').textContent=m.c;
  document.querySelectorAll('.lang-opt').forEach(o=>o.classList.toggle('on',o.dataset.l===l));
  document.documentElement.setAttribute('data-lang',l);
}

/* ══ SIDEBAR ═══════════════════════════════════════════════ */
const sb=document.getElementById('sb');
let mini=localStorage.getItem('sb_mini')==='1';
function setSb(m){mini=m;sb.classList.toggle('mini',m);localStorage.setItem('sb_mini',m?'1':'0')}
setSb(mini);
document.getElementById('sbToggle').addEventListener('click',()=>setSb(!mini));
function openSb(){sb.classList.add('mob-open');document.getElementById('sbo').classList.add('show')}
function closeSb(){sb.classList.remove('mob-open');document.getElementById('sbo').classList.remove('show')}

/* ══ SCROLL VERS ATTENTE ═══════════════════════════════════ */
function scrollToAttente(){
  const el=document.getElementById('sec-attente');
  if(el) el.scrollIntoView({behavior:'smooth',block:'start'});
}

/* ══ MODAL DÉCONNEXION ═════════════════════════════════════ */
const logoutModal=document.getElementById('logoutModal');
function openLogoutModal(){
  document.getElementById('userDd').classList.remove('open');
  document.getElementById('userChip').classList.remove('open');
  document.getElementById('langDd').classList.remove('open');
  logoutModal.classList.add('show');
  document.body.style.overflow='hidden';
}
function closeLogoutModal(){
  logoutModal.classList.remove('show');
  document.body.style.overflow='';
}
document.getElementById('cancelLogout').addEventListener('click',closeLogoutModal);
logoutModal.addEventListener('click',e=>{if(e.target===logoutModal)closeLogoutModal()});
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeLogoutModal()});
document.getElementById('confirmLogout').addEventListener('click',function(){this.classList.add('loading')});

/* ══ MODAL REJET ═══════════════════════════════════════════ */
const rejetModal=document.getElementById('rejetModal');
function openRejetModal(cotisId){
  document.getElementById('rejetCotisId').value=cotisId;
  document.getElementById('rejetMotif').value='';
  rejetModal.classList.add('show');
  document.body.style.overflow='hidden';
  setTimeout(()=>document.getElementById('rejetMotif').focus(),200);
}
function closeRejetModal(){
  rejetModal.classList.remove('show');
  document.body.style.overflow='';
}
document.getElementById('cancelRejet').addEventListener('click',closeRejetModal);
rejetModal.addEventListener('click',e=>{if(e.target===rejetModal)closeRejetModal()});
document.addEventListener('keydown',e=>{
  if(e.key==='Escape'&&rejetModal.classList.contains('show'))closeRejetModal();
});

/* ══ DROPDOWNS ═════════════════════════════════════════════ */
document.getElementById('themeBtn').addEventListener('click',()=>applyTheme(theme==='dark'?'light':'dark'));
const lBtn=document.getElementById('langBtn'),lDd=document.getElementById('langDd');
lBtn.addEventListener('click',e=>{e.stopPropagation();lDd.classList.toggle('open')});
document.querySelectorAll('.lang-opt').forEach(o=>{
  o.addEventListener('click',()=>{applyLang(o.dataset.l);lDd.classList.remove('open')});
});
const userChip=document.getElementById('userChip'),userDd=document.getElementById('userDd');
userChip.addEventListener('click',e=>{
  e.stopPropagation();
  const open=userDd.classList.toggle('open');
  userChip.classList.toggle('open',open);
  lDd.classList.remove('open');
});
document.addEventListener('click',()=>{
  lDd.classList.remove('open');
  userDd.classList.remove('open');
  userChip.classList.remove('open');
});

/* ══ CHART ═════════════════════════════════════════════════ */
const chartLabels=<?=json_encode($labels)?>;
const chartData  =<?=json_encode($totaux)?>;
let myChart=null,activeType='bar';
function tc(){
  const l=theme==='light';
  return{
    grid:l?'rgba(0,0,0,.06)':'rgba(255,255,255,.05)',tk:l?'#64748b':'#4b5e78',
    xtk:l?'#334155':'#8b9cb5',tbg:l?'#fff':'#101828',tbdr:l?'rgba(0,0,0,.09)':'rgba(255,255,255,.08)',
    ttl:l?'#64748b':'#8b9cb5',tbd:l?'#0f172a':'#f1f5f9',ptbdr:l?'#eef2f8':'#080c14'
  };
}
function buildChart(type){
  activeType=type;
  const ctx=document.getElementById('mainChart');
  if(myChart)myChart.destroy();
  const c=tc(),has=chartData.length>0,lb=has?chartLabels:['—'],dt=has?chartData:[0];
  const isDo=type==='doughnut';
  const grad=ctx.getContext('2d').createLinearGradient(0,0,0,230);
  grad.addColorStop(0,'rgba(59,130,246,.42)');
  grad.addColorStop(1,'rgba(59,130,246,.01)');
  myChart=new Chart(ctx,{
    type:isDo?'doughnut':type,
    data:{labels:lb,datasets:[{
      label:'FCFA',data:dt,
      backgroundColor:isDo?['#3b82f6','#10b981','#f0b429','#ef4444','#a78bfa','#22d3ee']:(type==='bar'?'#3b82f6':grad),
      borderColor:isDo?'transparent':'#3b82f6',
      borderWidth:type==='line'?2.2:0,borderRadius:type==='bar'?7:0,borderSkipped:false,
      fill:type==='line',tension:.42,
      pointBackgroundColor:'#3b82f6',pointBorderColor:c.ptbdr,pointBorderWidth:2,
      pointRadius:type==='line'?4:0,hoverOffset:isDo?10:0,cutout:isDo?'65%':undefined,
    }]},
    options:{
      responsive:true,maintainAspectRatio:false,
      animation:{duration:600,easing:'easeOutQuart'},
      plugins:{
        legend:{display:isDo,position:'right',labels:{color:c.xtk,font:{family:'Sora',size:11},padding:12,boxWidth:10,borderRadius:4}},
        tooltip:{backgroundColor:c.tbg,borderColor:c.tbdr,borderWidth:1,titleColor:c.ttl,bodyColor:c.tbd,
          titleFont:{family:'Sora',size:11},bodyFont:{family:'JetBrains Mono',size:13,weight:'600'},padding:11,
          callbacks:{label:x=>' '+(x.parsed.y??x.parsed).toLocaleString('fr-FR')+' FCFA'}
        }
      },
      scales:isDo?{x:{display:false},y:{display:false}}:{
        y:{grid:{color:c.grid,drawBorder:false},ticks:{color:c.tk,font:{family:'JetBrains Mono',size:11},callback:v=>(v>=1000?(v/1000).toFixed(0)+'k':v)+' F'},border:{display:false}},
        x:{grid:{display:false},ticks:{color:c.xtk,font:{family:'Sora',size:11}},border:{display:false}}
      }
    }
  });
}
document.querySelectorAll('#chartTgl .tgl').forEach(btn=>{
  btn.addEventListener('click',function(){
    document.querySelectorAll('#chartTgl .tgl').forEach(b=>b.classList.remove('on'));
    this.classList.add('on'); buildChart(this.dataset.t);
  });
});

/* ══ COUNTERS ══════════════════════════════════════════════ */
function animateCounters(){
  document.querySelectorAll('[data-count]').forEach(el=>{
    const target=parseInt(el.dataset.count,10),suf=el.dataset.suf||'';
    const dur=1100,t0=performance.now();
    const tick=now=>{
      const p=Math.min((now-t0)/dur,1),e=1-Math.pow(1-p,3);
      el.textContent=Math.round(e*target).toLocaleString('fr-FR')+suf;
      if(p<1)requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });
}

/* ══ REVEAL ════════════════════════════════════════════════ */
function reveal(){
  document.querySelectorAll('.stat-card').forEach((el,i)=>setTimeout(()=>el.classList.add('in'),100+i*75));
  document.querySelectorAll('.tour-item').forEach((el,i)=>setTimeout(()=>el.classList.add('in'),350+i*55));
  document.querySelectorAll('.act-item').forEach((el,i) =>setTimeout(()=>el.classList.add('in'),400+i*50));
  document.querySelectorAll('#cotisBody tr').forEach((el,i)=>setTimeout(()=>el.classList.add('in'),500+i*40));
  setTimeout(()=>document.querySelectorAll('.kpi-bar').forEach(b=>b.style.width=b.dataset.pct+'%'),600);
}

/* ══ TABLE FILTER + PAGINATION ════════════════════════════ */
const PP=8;let pg=1;
function filter(){
  const q=document.getElementById('tblQ').value.toLowerCase().trim();
  const s=document.getElementById('tblS').value;
  const rows=[...document.querySelectorAll('#cotisBody tr[data-search]')];
  const filtered=rows.filter(r=>(!q||r.dataset.search.includes(q))&&(!s||r.dataset.st===s));
  const tot=filtered.length,pages=Math.max(1,Math.ceil(tot/PP));
  if(pg>pages)pg=1;
  const from=(pg-1)*PP,to=from+PP;
  rows.forEach(r=>r.style.display='none');
  filtered.forEach((r,i)=>{if(i>=from&&i<to)r.style.display=''});
  document.getElementById('pgInfo').textContent=`${tot?from+1:0}–${Math.min(to,tot)} / ${tot}`;
  const pb=document.getElementById('pgBtns');pb.innerHTML='';
  const mk=(txt,p,dis)=>{
    const b=document.createElement('button');
    b.className='pg-btn'+(p===pg?' on':'');b.textContent=txt;b.disabled=dis;
    b.onclick=()=>{pg=p;filter()};return b;
  };
  pb.appendChild(mk('‹',pg-1,pg===1));
  for(let p2=1;p2<=pages;p2++)pb.appendChild(mk(p2,p2,false));
  pb.appendChild(mk('›',pg+1,pg===pages));
}
document.getElementById('tblQ').addEventListener('input',()=>{pg=1;filter()});
document.getElementById('tblS').addEventListener('change',()=>{pg=1;filter()});

/* ══ TOAST ═════════════════════════════════════════════════ */
function showToast(text,type='success'){
  const icons={success:'fas fa-check-circle',error:'fas fa-times-circle'};
  const tc=document.getElementById('toast-container');
  const t=document.createElement('div');
  t.className=`toast-msg ${type}`;
  t.innerHTML=`<i class="${icons[type]}" style="font-size:1rem;flex-shrink:0;color:${type==='success'?'var(--green)':'var(--red)'}"></i><span>${text}</span>`;
  tc.appendChild(t);
  setTimeout(()=>{t.classList.add('out');setTimeout(()=>t.remove(),320)},4500);
}

/* Flash PHP */
const flash=document.getElementById('php-flash');
if(flash){
  showToast(flash.dataset.text,flash.dataset.type==='success'?'success':'error');
  flash.remove();
}

/* ══ INIT ══════════════════════════════════════════════════ */
window.addEventListener('load',()=>{
  applyTheme(theme);
  applyLang(lang);
  document.getElementById('loader').classList.add('out');
  reveal();
  animateCounters();
  buildChart('bar');
  filter();
});
</script>
</body>
</html>