<?php
// ═══════════════════════════════════════════════════════════
//  versements.php  —  Gestion des versements (Admin)
// ═══════════════════════════════════════════════════════════
session_start();

if (empty($_SESSION['user'])) {
    header('Location: login.php?reason=session_expired'); exit;
}
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ── Déconnexion ────────────────────────────────────────────
if (
    isset($_GET['logout']) && $_GET['logout'] === '1' &&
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
    header('Location: login.php?msg=logged_out&user=' . urlencode($loggedOutName)); exit;
}

require_once 'db.php';
$db = getDB();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function fmt($n): string { return number_format((float)$n, 0, ',', ' ') . ' FCFA'; }

$isAdmin   = ($_SESSION['user']['role'] ?? '') === 'admin';
$userName  = $_SESSION['user']['prenom'] ?? 'Admin';
$userNom   = $_SESSION['user']['nom']    ?? '';
$userEmail = $_SESSION['user']['email']  ?? 'admin@tontineapp.cm';
$userRole  = $isAdmin ? 'Administrateur' : 'Membre';
$userInit  = strtoupper(substr($userName,0,1).substr($userNom,0,1));
$lastLogin = isset($_SESSION['user']['last_login'])
             ? date('d/m/Y à H:i', strtotime($_SESSION['user']['last_login']))
             : date('d/m/Y à H:i');
$logoutUrl = '?logout=1&token=' . urlencode($csrfToken);

// ── Traitement POST : valider / rejeter ────────────────────
$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = $_POST['action']    ?? '';
    $cotisId   = (int)($_POST['cotis_id'] ?? 0);
    $motif     = trim($_POST['motif'] ?? '');

    if (in_array($action, ['valider','rejeter']) && $cotisId > 0) {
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
                $msg = $db->real_escape_string("Votre versement de {$montantFmt} FCFA pour « {$tontineNom} » a été validé. Merci !");
                $db->query("INSERT INTO notifications (membre_id, titre, message, type) VALUES ($membreId, 'Versement validé ✅', '$msg', 'success')");
                $flash = ['type'=>'success','text'=>"Versement de {$montantFmt} FCFA de {$prenomNom} validé."];
            } else {
                $db->query("UPDATE cotisations SET statut='retard', date_validation=NOW() WHERE id=$cotisId");
                $raison = $motif ?: 'Aucun motif précisé.';
                $msg    = $db->real_escape_string("Votre versement de {$montantFmt} FCFA pour « {$tontineNom} » a été rejeté. Motif : {$raison}");
                $db->query("INSERT INTO notifications (membre_id, titre, message, type) VALUES ($membreId, 'Versement rejeté ❌', '$msg', 'danger')");
                $flash = ['type'=>'error','text'=>"Versement de {$prenomNom} rejeté."];
            }
        } else {
            $flash = ['type'=>'error','text'=>'Cotisation introuvable ou déjà traitée.'];
        }
    }
}

// ── Stats ──────────────────────────────────────────────────
$stats['total']      = (int)$db->query("SELECT COUNT(*) as n FROM cotisations")->fetch_assoc()['n'];
$stats['validees']   = (int)$db->query("SELECT COUNT(*) as n FROM cotisations WHERE statut='payee'")->fetch_assoc()['n'];
$stats['attente']    = (int)$db->query("SELECT COUNT(*) as n FROM cotisations WHERE statut='en_attente'")->fetch_assoc()['n'];
$stats['retards']    = (int)$db->query("SELECT COUNT(*) as n FROM cotisations WHERE statut='retard'")->fetch_assoc()['n'];
$stats['montant']    = (float)$db->query("SELECT COALESCE(SUM(montant),0) as n FROM cotisations WHERE statut='payee'")->fetch_assoc()['n'];

// ── Tous les versements ────────────────────────────────────
$allVers = $db->query("
    SELECT c.id, c.montant, c.date_paiement, c.date_validation, c.statut,
           c.type_paiement, c.reference_paiement, c.preuve_paiement,
           m.prenom, m.nom, m.telephone,
           t.nom as tontine_nom, t.montant_cotisation
    FROM cotisations c
    JOIN membres m ON c.membre_id = m.id
    JOIN tontines t ON c.tontine_id = t.id
    ORDER BY c.date_paiement DESC
");
$versRows = [];
while ($r = $allVers->fetch_assoc()) $versRows[] = $r;

// ── Tontines pour le filtre ────────────────────────────────
$tontinesQuery = $db->query("SELECT id, nom FROM tontines ORDER BY nom");
$tontines = [];
while ($t = $tontinesQuery->fetch_assoc()) $tontines[] = $t;

// ── Notifs ─────────────────────────────────────────────────
$nbNotifs = (int)($db->query("SELECT COUNT(*) as n FROM notifications WHERE lu=0")->fetch_assoc()['n'] ?? 0);

$modes = ['especes'=>'💵 Espèces','orange_money'=>'🟠 Orange Money','mtn_money'=>'🟡 MTN Money','virement'=>'🏦 Virement'];
?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>TontineApp — Versements</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<style>
/* ════════════════════════════════════════
   TOKENS
════════════════════════════════════════ */
:root{
  --sb-w:258px; --sb-mini:66px; --top-h:62px;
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
.sidebar{width:var(--sb-w);min-width:var(--sb-w);background:var(--bg-sb);border-right:1px solid var(--bdr);display:flex;flex-direction:column;height:100vh;position:relative;z-index:200;overflow:hidden;transition:width var(--dur) var(--ease),min-width var(--dur) var(--ease),transform var(--dur) var(--ease)}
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
.nav-link.warn{color:var(--sb-text)}
.nav-link.warn.on{background:var(--orange-d);color:var(--orange)}
.nav-link.warn.on::before{background:var(--orange)}
.nav-link .ni{width:32px;height:32px;border-radius:8px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:.88rem;transition:background var(--dur) var(--ease)}
.nav-link:hover .ni,.nav-link.on .ni{background:var(--bg-sb-sec)}
.nav-lbl{flex:1;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sidebar.mini .nav-lbl{opacity:0;width:0}
.sidebar.mini .nav-link{justify-content:center;padding:.58rem;margin:.06rem .68rem}
.nb{background:var(--red);color:#fff;border-radius:999px;font-size:.6rem;font-weight:700;padding:.08rem .38rem;flex-shrink:0}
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
.lang-btn:hover{background:var(--bg-hover);color:var(--t1)}
.lang-dd{position:absolute;top:calc(100% + .45rem);right:0;background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:var(--r);min-width:145px;overflow:hidden;box-shadow:0 18px 52px rgba(0,0,0,.4);opacity:0;visibility:hidden;transform:translateY(-5px);transition:all .2s;z-index:999}
.lang-dd.open{opacity:1;visibility:visible;transform:translateY(0)}
.lang-opt{display:flex;align-items:center;gap:.6rem;padding:.58rem 1rem;font-size:.79rem;font-weight:500;cursor:pointer;color:var(--t2);transition:background var(--dur) var(--ease),color var(--dur) var(--ease)}
.lang-opt:hover{background:var(--bg-hover);color:var(--t1)}
.lang-opt.on{color:var(--blue);font-weight:700}
.user-wrap{position:relative}
.user-chip{display:flex;align-items:center;gap:.5rem;background:var(--bg-input);border:1px solid var(--bdr);border-radius:999px;padding:.25rem .7rem .25rem .25rem;cursor:pointer;transition:border-color var(--dur) var(--ease);user-select:none}
.user-chip:hover{border-color:var(--bdr-md)}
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
.udd-item .udd-ico{width:28px;height:28px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.76rem;flex-shrink:0}
.udd-item:hover .udd-ico{background:var(--bg-sb-sec)}
.udd-item.danger{color:var(--red)}
.udd-item.danger:hover{background:var(--red-d)}
.udd-sep{height:1px;background:var(--bdr);margin:.25rem 0}

/* ════ LOGOUT MODAL ════ */
.modal-bg{position:fixed;inset:0;z-index:5000;background:rgba(0,0,0,.65);backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;opacity:0;visibility:hidden;transition:all .22s}
.modal-bg.show{opacity:1;visibility:visible}
.modal{background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:18px;padding:2rem 2rem 1.6rem;width:360px;max-width:92vw;box-shadow:0 32px 80px rgba(0,0,0,.5);transform:scale(.92) translateY(10px);transition:transform .25s;text-align:center}
.modal-bg.show .modal{transform:scale(1) translateY(0)}
.modal-ico{width:62px;height:62px;border-radius:18px;margin:0 auto 1.1rem;display:flex;align-items:center;justify-content:center;font-size:1.5rem}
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

/* ════ MODAL VALIDATION ════ */
.modal-valider{width:420px;text-align:left}
.modal-valider h3,.modal-rejet h3{text-align:center;margin-bottom:.4rem}
.modal-valider p,.modal-rejet p{text-align:center;margin-bottom:1rem}
.modal-rejet{width:420px;text-align:left}
.v-field-m{margin-bottom:1rem}
.v-label-m{display:block;font-size:.75rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--t2);margin-bottom:.4rem}
.v-input-m{width:100%;background:var(--bg-input);border:1px solid var(--bdr);color:var(--t1);border-radius:var(--r-sm);padding:.6rem .85rem;font-size:.84rem;font-family:'Sora',sans-serif;outline:none;transition:border-color .2s}
.v-input-m:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.v-input-m.red:focus{border-color:var(--red);box-shadow:0 0 0 3px rgba(239,68,68,.1)}
/* Versement info card inside modal */
.vers-info-card{background:var(--bg-input);border:1px solid var(--bdr);border-radius:var(--r-sm);padding:.85rem 1rem;margin-bottom:1rem;display:flex;flex-direction:column;gap:.35rem}
.vic-row{display:flex;justify-content:space-between;font-size:.8rem}
.vic-row span{color:var(--t2)}
.vic-row b{color:var(--t1);font-weight:600}
.vic-amount{font-family:'JetBrains Mono',monospace;font-weight:700;font-size:1.05rem;color:var(--green)}
.btn-valider-conf{flex:1;padding:.65rem;border-radius:var(--r-sm);background:linear-gradient(135deg,var(--green),#059669);border:none;color:#fff;font-size:.84rem;font-weight:700;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:.4rem}
.btn-valider-conf:hover{transform:translateY(-1px);box-shadow:0 4px 16px rgba(16,185,129,.4)}
.btn-rejeter-conf{flex:1;padding:.65rem;border-radius:var(--r-sm);background:linear-gradient(135deg,#ef4444,#b91c1c);border:none;color:#fff;font-size:.84rem;font-weight:700;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:.4rem}
.btn-rejeter-conf:hover{transform:translateY(-1px);box-shadow:0 4px 16px rgba(239,68,68,.4)}

/* ════ MODAL PREUVE ════ */
.modal-preuve{width:560px;max-width:96vw;text-align:center}
.preuve-img-wrap{background:var(--bg-input);border:1px solid var(--bdr);border-radius:var(--r-sm);overflow:hidden;margin-bottom:1rem;min-height:200px;display:flex;align-items:center;justify-content:center}
.preuve-img-wrap img{max-width:100%;max-height:420px;display:block}
.preuve-no-img{padding:2.5rem;color:var(--t3);font-size:.85rem}
.preuve-no-img i{display:block;font-size:2rem;margin-bottom:.5rem;opacity:.4}

/* ════ PAGE ════ */
.page{flex:1;overflow-y:auto;padding:1.6rem 1.6rem 2.5rem;scroll-behavior:smooth}
.pg-head{margin-bottom:1.5rem;animation:fsd .5s var(--ease) both;display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:1rem}
.pg-head-left h1{font-size:clamp(1.3rem,2.4vw,1.65rem);font-weight:800;letter-spacing:-.04em;display:flex;align-items:center;gap:.6rem}
.pg-head-left p{font-size:.82rem;color:var(--t2);margin-top:.28rem}
.pg-icon{width:42px;height:42px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:1rem}

/* ════ STATS GRID ════ */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem;margin-bottom:1.4rem}
.stat-card{background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);padding:1.2rem 1.3rem;position:relative;overflow:hidden;cursor:default;opacity:0;transform:translateY(20px);transition:opacity .4s var(--ease),transform .4s var(--ease),box-shadow .3s,border-color .3s}
.stat-card.in{opacity:1;transform:translateY(0)}
.stat-card:hover{box-shadow:0 12px 38px rgba(0,0,0,.18);border-color:var(--bdr-md);transform:translateY(-2px)!important}
.sblob{position:absolute;top:-35px;right:-35px;width:110px;height:110px;border-radius:50%;background:var(--ca,var(--blue));opacity:.05;pointer-events:none}
.stat-card::after{content:'';position:absolute;bottom:0;left:0;right:0;height:2px;background:var(--ca,var(--blue));transform:scaleX(0);transform-origin:left;transition:transform .38s}
.stat-card:hover::after{transform:scaleX(1)}
.stat-top{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:.75rem}
.stat-ico{width:40px;height:40px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:.95rem;flex-shrink:0}
.trend{font-size:.67rem;font-weight:700;padding:.15rem .48rem;border-radius:999px}
.up{background:var(--green-d);color:var(--green)}
.dn{background:var(--red-d);color:var(--red)}
.neu{background:var(--blue-d);color:var(--blue)}
.warn-t{background:var(--orange-d);color:var(--orange)}
.stat-val{font-size:clamp(1.4rem,2.5vw,1.8rem);font-weight:800;font-family:'JetBrains Mono',monospace;line-height:1;letter-spacing:-.04em;color:var(--t1)}
.stat-lbl{font-size:.73rem;color:var(--t2);margin-top:.25rem}

/* ════ TOOLBAR ════ */
.toolbar{background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);padding:.85rem 1.2rem;display:flex;align-items:center;gap:.7rem;flex-wrap:wrap;margin-bottom:1.1rem;animation:fu .4s var(--ease) both}
.tbar-search{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t1);border-radius:999px;padding:.42rem 1rem .42rem 2.1rem;font-size:.8rem;font-family:'Sora',sans-serif;outline:none;width:210px;transition:border-color .2s,box-shadow .2s;position:relative}
.tbar-search:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(59,130,246,.1)}
.tbar-search-wrap{position:relative;flex-shrink:0}
.tbar-search-wrap .si{position:absolute;left:.8rem;top:50%;transform:translateY(-50%);color:var(--t3);font-size:.73rem;pointer-events:none}
.tbar-sel{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t2);border-radius:var(--r-sm);padding:.42rem .75rem;font-size:.78rem;font-family:'Sora',sans-serif;outline:none;cursor:pointer;transition:border-color .2s;height:36px}
.tbar-sel:focus{border-color:var(--blue)}
.tbar-date{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t2);border-radius:var(--r-sm);padding:.42rem .75rem;font-size:.78rem;font-family:'Sora',sans-serif;outline:none;height:36px;width:145px;transition:border-color .2s}
.tbar-date:focus{border-color:var(--blue)}
.tbar-right{display:flex;gap:.5rem;margin-left:auto;align-items:center;flex-wrap:wrap}
.btn-export{display:inline-flex;align-items:center;gap:.32rem;background:none;border:1px solid var(--bdr);color:var(--t2);border-radius:var(--r-sm);padding:.4rem .85rem;font-size:.76rem;font-weight:600;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s}
.btn-export:hover{background:var(--bg-hover);color:var(--t1);border-color:var(--bdr-md)}
.active-filters{display:flex;gap:.4rem;flex-wrap:wrap;align-items:center}
.filter-chip{display:inline-flex;align-items:center;gap:.35rem;background:var(--blue-d);color:var(--blue);border:1px solid rgba(59,130,246,.25);border-radius:999px;padding:.18rem .55rem;font-size:.71rem;font-weight:600;cursor:pointer}
.filter-chip:hover{background:var(--red-d);color:var(--red);border-color:rgba(239,68,68,.2)}

/* ════ TABLE CARD ════ */
.tbl-card{background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);overflow:hidden;animation:fu .45s var(--ease) .1s both}
.tbl-head{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;padding:.9rem 1.2rem;border-bottom:1px solid var(--bdr)}
.tbl-title{display:flex;align-items:center;gap:.5rem;font-size:.87rem;font-weight:700;color:var(--t1)}
.tbl-cico{width:28px;height:28px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.76rem}
.pg-info-wrap{display:flex;align-items:center;gap:.5rem;font-size:.74rem;color:var(--t2)}
.dtbl{width:100%;border-collapse:collapse;font-size:.8rem}
.dtbl thead tr{background:rgba(255,255,255,.022)}
[data-theme="light"] .dtbl thead tr{background:rgba(0,0,0,.022)}
.dtbl th{padding:.62rem 1rem;text-align:left;color:var(--t3);font-weight:700;font-size:.67rem;letter-spacing:.08em;text-transform:uppercase;border-bottom:1px solid var(--bdr);white-space:nowrap;cursor:pointer;user-select:none;transition:color .2s}
.dtbl th:hover{color:var(--t2)}
.dtbl th.sort-asc::after{content:'  ↑';color:var(--blue)}
.dtbl th.sort-desc::after{content:'  ↓';color:var(--blue)}
.dtbl td{padding:.75rem 1rem;border-bottom:1px solid rgba(255,255,255,.03);color:var(--t1);vertical-align:middle}
[data-theme="light"] .dtbl td{border-bottom-color:rgba(0,0,0,.04)}
.dtbl tbody tr{transition:background .18s;opacity:0;transform:translateX(-5px)}
.dtbl tbody tr.in{opacity:1;transform:translateX(0);transition:opacity .28s var(--ease),transform .28s var(--ease),background .18s}
.dtbl tbody tr:hover{background:var(--bg-hover)}
.dtbl tbody tr:last-child td{border-bottom:none}
.mono{font-family:'JetBrains Mono',monospace;font-size:.75rem}
.amt-g{font-family:'JetBrains Mono',monospace;font-weight:700;color:var(--green)}
.amt-o{font-family:'JetBrains Mono',monospace;font-weight:700;color:var(--orange)}
.mc{display:flex;align-items:center;gap:.55rem}
.m-av{width:28px;height:28px;border-radius:50%;background:var(--blue-d);color:var(--blue);display:flex;align-items:center;justify-content:center;font-size:.64rem;font-weight:700;flex-shrink:0;border:1px solid rgba(59,130,246,.18)}
.bdg{display:inline-flex;align-items:center;gap:.26rem;padding:.18rem .56rem;border-radius:999px;font-size:.67rem;font-weight:700;letter-spacing:.03em;white-space:nowrap}
.bdg-dot{width:5px;height:5px;border-radius:50%;background:currentColor;animation:blink 1.6s ease infinite}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.3}}
.payee{background:var(--green-d);color:var(--green)}
.retard{background:var(--red-d);color:var(--red)}
.en_attente{background:var(--orange-d);color:var(--orange)}
.mode-chip{display:inline-flex;align-items:center;gap:.22rem;font-size:.71rem;color:var(--t2);white-space:nowrap}

/* Action buttons in table */
.tbl-actions{display:flex;align-items:center;gap:.35rem;flex-wrap:nowrap}
.tbl-btn{display:inline-flex;align-items:center;gap:.28rem;padding:.32rem .65rem;border-radius:6px;font-size:.71rem;font-weight:700;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s;border:1px solid transparent;white-space:nowrap}
.tbl-btn-green{background:var(--green-d);color:var(--green);border-color:rgba(16,185,129,.2)}
.tbl-btn-green:hover{background:var(--green);color:#fff;border-color:var(--green)}
.tbl-btn-red{background:var(--red-d);color:var(--red);border-color:rgba(239,68,68,.2)}
.tbl-btn-red:hover{background:var(--red);color:#fff;border-color:var(--red)}
.tbl-btn-blue{background:var(--blue-d);color:var(--blue);border-color:rgba(59,130,246,.2)}
.tbl-btn-blue:hover{background:var(--blue);color:#fff;border-color:var(--blue)}
.tbl-btn-gray{background:var(--bg-input);color:var(--t2);border-color:var(--bdr)}
.tbl-btn-gray:hover{background:var(--bg-hover);color:var(--t1)}

/* Pagination */
.pg-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.45rem;padding:.75rem 1.05rem;border-top:1px solid var(--bdr)}
.pg-info{font-size:.73rem;color:var(--t2)}
.pg-btns{display:flex;gap:.3rem;flex-wrap:wrap}
.pg-btn{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t2);border-radius:6px;padding:.22rem .58rem;font-size:.71rem;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s;min-width:28px;text-align:center}
.pg-btn:hover:not(:disabled){background:var(--blue);color:#fff;border-color:var(--blue)}
.pg-btn.on{background:var(--blue);color:#fff;border-color:var(--blue)}
.pg-btn:disabled{opacity:.3;cursor:not-allowed}

/* Empty state */
.empty-state{padding:3.5rem;text-align:center;color:var(--t3)}
.empty-state i{display:block;font-size:2.2rem;margin-bottom:.75rem;opacity:.3}
.empty-state p{font-size:.85rem}

/* Ref chip */
.ref-chip{display:inline-flex;align-items:center;gap:.25rem;background:var(--bg-input);border-radius:5px;padding:.12rem .4rem;font-size:.68rem;font-family:'JetBrains Mono',monospace;color:var(--t3);max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

/* ════ TOAST ════ */
#toast-container{position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;display:flex;flex-direction:column;gap:.5rem}
.toast-msg{display:flex;align-items:center;gap:.75rem;padding:.85rem 1.25rem;background:var(--bg-card);border:1px solid var(--bdr-md);color:var(--t1);border-radius:12px;font-size:.88rem;box-shadow:0 8px 32px rgba(0,0,0,.3);min-width:280px;animation:toastIn .35s cubic-bezier(.34,1.56,.64,1) both}
.toast-msg.success{border-left:4px solid var(--green)}
.toast-msg.error  {border-left:4px solid var(--red)}
.toast-msg.out{animation:toastOut .3s ease forwards}
@keyframes toastIn {from{opacity:0;transform:translateX(30px) scale(.9)}to{opacity:1;transform:none}}
@keyframes toastOut{to{opacity:0;transform:translateX(30px)}}

/* Sb overlay */
.sb-overlay{display:none;position:fixed;inset:0;z-index:150;background:rgba(0,0,0,.55);backdrop-filter:blur(3px)}
.sb-overlay.show{display:block}

/* Loader */
#loader{position:fixed;inset:0;z-index:9999;background:var(--bg);display:flex;align-items:center;justify-content:center;transition:opacity .4s,visibility .4s}
#loader.out{opacity:0;visibility:hidden;pointer-events:none}
.lr{width:46px;height:46px;border:3px solid var(--bdr);border-top-color:var(--gold);border-radius:50%;animation:spin .7s linear infinite}

/* Keyframes */
@keyframes fsd{from{opacity:0;transform:translateY(-12px)}to{opacity:1;transform:translateY(0)}}
@keyframes fu {from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}

/* Responsive */
@media(max-width:900px){.sidebar{position:fixed;left:0;top:0;transform:translateX(-100%)}.sidebar.mob-open{transform:translateX(0)}.tp-burger{display:flex}.tp-search{max-width:190px}.page{padding:1.1rem .9rem 2rem}}
@media(max-width:680px){.tp-search{display:none}.dtbl th:nth-child(3),.dtbl td:nth-child(3),.dtbl th:nth-child(5),.dtbl td:nth-child(5){display:none}}
@media(max-width:480px){.stats-grid{grid-template-columns:1fr 1fr}.tbar-date{display:none}}
</style>
</head>
<body>

<!-- ══ MODAL DÉCONNEXION ══ -->
<div class="modal-bg" id="logoutModal" role="dialog" aria-modal="true">
  <div class="modal">
    <div class="modal-ico" style="background:var(--red-d);color:var(--red)"><i class="fas fa-right-from-bracket"></i></div>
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

<!-- ══ MODAL VALIDER ══ -->
<div class="modal-bg" id="validerModal" role="dialog" aria-modal="true">
  <div class="modal modal-valider">
    <div class="modal-ico" style="background:var(--green-d);color:var(--green)"><i class="fas fa-check-circle"></i></div>
    <h3>Valider le versement</h3>
    <p style="margin-bottom:.75rem">Vérifiez les informations avant de confirmer.</p>
    <div class="vers-info-card" id="valider-info"></div>
    <form method="POST" id="validerForm">
      <input type="hidden" name="action"   value="valider">
      <input type="hidden" name="cotis_id" id="validerCotisId" value="">
      <div class="modal-btns">
        <button type="button" class="btn-cancel" id="cancelValider"><i class="fas fa-xmark" style="margin-right:.35rem"></i>Annuler</button>
        <button type="submit" class="btn-valider-conf"><i class="fas fa-check"></i> Confirmer</button>
      </div>
    </form>
  </div>
</div>

<!-- ══ MODAL REJETER ══ -->
<div class="modal-bg" id="rejetModal" role="dialog" aria-modal="true">
  <div class="modal modal-rejet">
    <div class="modal-ico" style="background:var(--red-d);color:var(--red)"><i class="fas fa-ban"></i></div>
    <h3>Rejeter le versement</h3>
    <p style="margin-bottom:.75rem">Un motif sera envoyé au membre par notification.</p>
    <div class="vers-info-card" id="rejet-info"></div>
    <form method="POST" id="rejetForm">
      <input type="hidden" name="action"   value="rejeter">
      <input type="hidden" name="cotis_id" id="rejetCotisId" value="">
      <div class="v-field-m">
        <label class="v-label-m">Motif du rejet (optionnel)</label>
        <input type="text" name="motif" id="rejetMotif" class="v-input-m red"
               placeholder="Ex: Preuve illisible, montant incorrect…">
      </div>
      <div class="modal-btns">
        <button type="button" class="btn-cancel" id="cancelRejet"><i class="fas fa-xmark" style="margin-right:.35rem"></i>Annuler</button>
        <button type="submit" class="btn-rejeter-conf"><i class="fas fa-ban"></i> Confirmer</button>
      </div>
    </form>
  </div>
</div>

<!-- ══ MODAL PREUVE ══ -->
<div class="modal-bg" id="preuveModal" role="dialog" aria-modal="true">
  <div class="modal modal-preuve">
    <div class="modal-ico" style="background:var(--blue-d);color:var(--blue);margin-bottom:.75rem"><i class="fas fa-image"></i></div>
    <h3 id="preuve-title" style="margin-bottom:.9rem">Preuve de paiement</h3>
    <div class="preuve-img-wrap" id="preuve-content"></div>
    <div style="display:flex;gap:.6rem;justify-content:center;flex-wrap:wrap">
      <a href="#" id="preuve-download" class="tbl-btn tbl-btn-blue" target="_blank">
        <i class="fas fa-download"></i>Télécharger
      </a>
      <button class="btn-cancel" onclick="closeModal('preuveModal')" style="flex:unset;padding:.5rem 1.1rem">Fermer</button>
    </div>
  </div>
</div>

<div id="loader"><div class="lr"></div></div>
<div class="sb-overlay" id="sbo" onclick="closeSb()"></div>
<div id="toast-container"></div>

<?php if ($flash): ?>
<div id="php-flash" data-type="<?=$flash['type']?>" data-text="<?=h($flash['text'])?>"></div>
<?php endif; ?>

<div class="shell">

<!-- ══ SIDEBAR ══════════════════════════════════════════════ -->
<aside class="sidebar" id="sb">
  <a href="index.php" class="sb-brand">
    <div class="sb-logo">🪙</div>
    <div class="sb-name"><strong>TontineApp</strong><span>Cameroun</span></div>
  </a>
  <button class="sb-toggle" id="sbToggle" title="Réduire"><i class="fas fa-chevron-left"></i></button>

  <div class="sb-body">
    <div class="sb-sep">Principal</div>
    <a href="index.php"       class="nav-link" data-tip="Dashboard">
      <div class="ni"><i class="fas fa-chart-pie"></i></div><span class="nav-lbl">Tableau de bord</span>
    </a>
    <a href="membres.php"     class="nav-link" data-tip="Membres">
      <div class="ni"><i class="fas fa-users"></i></div><span class="nav-lbl">Membres</span>
    </a>
    <a href="tontines.php"    class="nav-link" data-tip="Tontines">
      <div class="ni"><i class="fas fa-piggy-bank"></i></div><span class="nav-lbl">Tontines</span>
    </a>
    <a href="cotisations.php" class="nav-link" data-tip="Cotisations">
      <div class="ni"><i class="fas fa-coins"></i></div><span class="nav-lbl">Cotisations</span>
    </a>
    <a href="tours.php"       class="nav-link" data-tip="Tours">
      <div class="ni"><i class="fas fa-rotate"></i></div><span class="nav-lbl">Tours</span>
    </a>

    <div class="sb-sep">Gestion</div>
    <a href="versements.php"    class="nav-link warn on" data-tip="Versements">
      <div class="ni"><i class="fas fa-money-bill-transfer"></i></div>
      <span class="nav-lbl">Versements</span>
      <?php if($stats['attente']>0):?>
      <span class="nb orange"><?=$stats['attente']?></span>
      <?php endif?>
    </a>
    <a href="notifications.php" class="nav-link" data-tip="Notifications">
      <div class="ni"><i class="fas fa-bell"></i></div><span class="nav-lbl">Notifications</span>
      <?php if($nbNotifs>0):?><span class="nb"><?=$nbNotifs?></span><?php endif?>
    </a>
    <a href="rapports.php"      class="nav-link" data-tip="Rapports">
      <div class="ni"><i class="fas fa-file-chart-column"></i></div><span class="nav-lbl">Rapports</span>
    </a>

    <?php if($isAdmin):?>
    <div class="sb-sep">Administration</div>
    <a href="users.php"       class="nav-link adm" data-tip="Utilisateurs">
      <div class="ni"><i class="fas fa-users-cog"></i></div><span class="nav-lbl">Utilisateurs</span>
    </a>
    <a href="parametres.php"  class="nav-link adm" data-tip="Paramètres">
      <div class="ni"><i class="fas fa-sliders"></i></div><span class="nav-lbl">Paramètres</span>
    </a>
    <?php endif?>

    <div class="sb-sep">Compte</div>
    <button class="nav-link logout-sb" data-tip="Déconnecter" onclick="openLogoutModal()"
            style="width:100%;background:none;border:none;cursor:pointer;text-align:left">
      <div class="ni"><i class="fas fa-right-from-bracket"></i></div><span class="nav-lbl">Déconnexion</span>
    </button>
  </div>

  <div class="sb-foot">
    <div class="sb-av"><?=h($userInit)?></div>
    <div class="sb-pi">
      <div class="sb-pn"><?=h($userName)?></div>
      <div class="sb-pr"><?=$userRole?></div>
    </div>
  </div>
</aside>

<!-- ══ MAIN ═════════════════════════════════════════════════ -->
<div class="main">
  <header class="topbar">
    <button class="tp-burger" id="burger" onclick="openSb()"><i class="fas fa-bars"></i></button>
    <nav class="breadcrumb">
      <a href="index.php">TontineApp</a>
      <span class="sep">/</span>
      <span class="cur">Versements</span>
    </nav>
    <div class="tp-search">
      <i class="fas fa-search si"></i>
      <input type="text" placeholder="Rechercher un versement…" id="topSearch">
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
            <a href="profil.php"    class="udd-item"><div class="udd-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-user-circle"></i></div><span>Mon profil</span></a>
            <a href="parametres.php" class="udd-item"><div class="udd-ico" style="background:var(--purple-d);color:var(--purple)"><i class="fas fa-sliders"></i></div><span>Paramètres</span></a>
            <div class="udd-sep"></div>
            <button class="udd-item danger" onclick="openLogoutModal()" style="width:100%;background:none;border:none;cursor:pointer;text-align:left">
              <div class="udd-ico"><i class="fas fa-right-from-bracket"></i></div><span>Se déconnecter</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </header>

  <!-- ══ PAGE ══ -->
  <main class="page" id="page">

    <div class="pg-head">
      <div class="pg-head-left">
        <h1>
          <div class="pg-icon" style="background:var(--orange-d);color:var(--orange)"><i class="fas fa-money-bill-transfer"></i></div>
          Gestion des versements
        </h1>
        <p>Validez, rejetez et suivez tous les versements — <?=date('d M Y')?></p>
      </div>
      <?php if($stats['attente']>0):?>
      <div style="display:flex;align-items:center;gap:.5rem;background:var(--orange-d);border:1px solid rgba(249,115,22,.3);border-radius:var(--r);padding:.6rem 1rem;animation:fsd .4s var(--ease) both;cursor:pointer" onclick="filterByStatus('en_attente')">
        <i class="fas fa-hourglass-half" style="color:var(--orange);font-size:.9rem"></i>
        <span style="font-size:.82rem;font-weight:700;color:var(--orange)"><?=$stats['attente']?> en attente</span>
        <i class="fas fa-arrow-right" style="color:var(--orange);font-size:.72rem;opacity:.7"></i>
      </div>
      <?php endif?>
    </div>

    <!-- Stats -->
    <div class="stats-grid">
      <div class="stat-card" style="--ca:var(--blue);animation-delay:.04s">
        <div class="sblob"></div>
        <div class="stat-top">
          <div class="stat-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-list-check"></i></div>
          <span class="trend neu">Total</span>
        </div>
        <div class="stat-val" data-count="<?=$stats['total']?>">0</div>
        <div class="stat-lbl">Tous les versements</div>
      </div>
      <div class="stat-card" style="--ca:var(--green);animation-delay:.09s">
        <div class="sblob"></div>
        <div class="stat-top">
          <div class="stat-ico" style="background:var(--green-d);color:var(--green)"><i class="fas fa-check-circle"></i></div>
          <span class="trend up">✓ validé</span>
        </div>
        <div class="stat-val" data-count="<?=$stats['validees']?>">0</div>
        <div class="stat-lbl">Versements validés</div>
      </div>
      <div class="stat-card" style="--ca:var(--orange);animation-delay:.14s">
        <div class="sblob"></div>
        <div class="stat-top">
          <div class="stat-ico" style="background:var(--orange-d);color:var(--orange)"><i class="fas fa-hourglass-half"></i></div>
          <?php if($stats['attente']>0):?><span class="trend warn-t">⏳ action</span><?php endif?>
        </div>
        <div class="stat-val" data-count="<?=$stats['attente']?>">0</div>
        <div class="stat-lbl">En attente de validation</div>
      </div>
      <div class="stat-card" style="--ca:var(--red);animation-delay:.19s">
        <div class="sblob"></div>
        <div class="stat-top">
          <div class="stat-ico" style="background:var(--red-d);color:var(--red)"><i class="fas fa-ban"></i></div>
          <?php if($stats['retards']>0):?><span class="trend dn">⚠</span><?php endif?>
        </div>
        <div class="stat-val" data-count="<?=$stats['retards']?>">0</div>
        <div class="stat-lbl">Rejetés / Retards</div>
      </div>
      <div class="stat-card" style="--ca:var(--gold);animation-delay:.24s">
        <div class="sblob"></div>
        <div class="stat-top">
          <div class="stat-ico" style="background:var(--gold-d);color:var(--gold)"><i class="fas fa-coins"></i></div>
          <span class="trend neu">FCFA</span>
        </div>
        <div class="stat-val" style="font-size:1.25rem" data-currency="<?=$stats['montant']?>">0</div>
        <div class="stat-lbl">Montant total validé</div>
      </div>
    </div>

    <!-- Toolbar -->
    <div class="toolbar">
      <div class="tbar-search-wrap">
        <i class="fas fa-search si"></i>
        <input type="text" class="tbar-search" id="tblQ" placeholder="Nom, tontine, référence…">
      </div>
      <select class="tbar-sel" id="tblSt" onchange="applyFilters()">
        <option value="">Tous les statuts</option>
        <option value="en_attente">⏳ En attente</option>
        <option value="payee">✅ Validé</option>
        <option value="retard">❌ Rejeté / Retard</option>
      </select>
      <select class="tbar-sel" id="tblTon" onchange="applyFilters()">
        <option value="">Toutes les tontines</option>
        <?php foreach($tontines as $ton):?>
        <option value="<?=h($ton['nom'])?>"><?=h($ton['nom'])?></option>
        <?php endforeach?>
      </select>
      <select class="tbar-sel" id="tblMode" onchange="applyFilters()">
        <option value="">Tous les modes</option>
        <option value="especes">💵 Espèces</option>
        <option value="orange_money">🟠 Orange Money</option>
        <option value="mtn_money">🟡 MTN Money</option>
        <option value="virement">🏦 Virement</option>
      </select>
      <input type="date" class="tbar-date" id="tblDate" onchange="applyFilters()" title="Filtrer par date">
      <div class="tbar-right">
        <div class="active-filters" id="activeFilters"></div>
        <button class="btn-export" onclick="exportCSV()"><i class="fas fa-file-csv"></i>Export CSV</button>
        <button class="btn-export" onclick="window.print()"><i class="fas fa-print"></i>Imprimer</button>
      </div>
    </div>

    <!-- Table -->
    <div class="tbl-card">
      <div class="tbl-head">
        <div class="tbl-title">
          <div class="tbl-cico" style="background:var(--orange-d);color:var(--orange)"><i class="fas fa-table"></i></div>
          <span>Tous les versements</span>
        </div>
        <div class="pg-info-wrap">
          <span id="pgInfo" style="font-size:.73rem;color:var(--t2)"></span>
        </div>
      </div>
      <div style="overflow-x:auto">
        <table class="dtbl" id="mainTable">
          <thead>
            <tr>
              <th data-col="0" onclick="sortTable(0)">Membre</th>
              <th data-col="1" onclick="sortTable(1)">Tontine</th>
              <th data-col="2" onclick="sortTable(2)">Montant</th>
              <th data-col="3" onclick="sortTable(3)">Mode</th>
              <th data-col="4" onclick="sortTable(4)">Date</th>
              <th data-col="5" onclick="sortTable(5)">Statut</th>
              <th>Preuve</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="versBody">
          <?php foreach($versRows as $v):
            $ini = strtoupper(substr($v['prenom'],0,1).substr($v['nom'],0,1));
            $ml  = $modes[$v['type_paiement']] ?? $v['type_paiement'];
            $dt  = $v['date_paiement'] ? date('d/m/Y H:i', strtotime($v['date_paiement'])) : '—';
            $dtData = $v['date_paiement'] ? date('Y-m-d', strtotime($v['date_paiement'])) : '';
            $labelSt = $v['statut']==='payee' ? 'Validé' : ($v['statut']==='en_attente' ? 'En attente' : 'Rejeté');
            $isAttente = $v['statut'] === 'en_attente';
            $prenomNom = h($v['prenom']).' '.h($v['nom']);
            $montantFmt = number_format($v['montant'],0,',',' ');
          ?>
          <tr
            data-search="<?=strtolower(h($v['prenom']).' '.h($v['nom']).' '.h($v['tontine_nom']).' '.h($v['reference_paiement']??''))?>"
            data-st="<?=h($v['statut'])?>"
            data-ton="<?=h($v['tontine_nom'])?>"
            data-mode="<?=h($v['type_paiement'])?>"
            data-date="<?=h($dtData?:'0000-00-00')?>">
            <td>
              <div class="mc">
                <div class="m-av"><?=$ini?></div>
                <div>
                  <div style="font-weight:600;font-size:.81rem"><?=$prenomNom?></div>
                  <?php if($v['telephone']):?>
                  <div style="font-size:.69rem;color:var(--t3)"><?=h($v['telephone'])?></div>
                  <?php endif?>
                </div>
              </div>
            </td>
            <td style="color:var(--t2);font-size:.79rem;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=h($v['tontine_nom'])?></td>
            <td>
              <span class="<?=$isAttente?'amt-o':'amt-g'?>"><?=$montantFmt?> FCFA</span>
              <?php if($v['reference_paiement']):?>
              <div style="margin-top:.2rem"><span class="ref-chip"><i class="fas fa-hashtag" style="font-size:.6rem"></i><?=h($v['reference_paiement'])?></span></div>
              <?php endif?>
            </td>
            <td><span class="mode-chip"><?=$ml?></span></td>
            <td>
              <span class="mono"><?=date('d/m/Y', strtotime($v['date_paiement']))?></span>
              <div style="font-size:.67rem;color:var(--t3)"><?=date('H:i', strtotime($v['date_paiement']))?></div>
            </td>
            <td>
              <span class="bdg <?=h($v['statut'])?>"><span class="bdg-dot"></span><?=$labelSt?></span>
              <?php if($v['date_validation'] && $v['statut']!=='en_attente'):?>
              <div style="font-size:.66rem;color:var(--t3);margin-top:.15rem">
                <i class="fas fa-clock" style="font-size:.58rem"></i>
                <?=date('d/m H:i',strtotime($v['date_validation']))?>
              </div>
              <?php endif?>
            </td>
            <td>
              <?php if($v['preuve_paiement']):?>
              <button class="tbl-btn tbl-btn-blue"
                onclick="showPreuve(<?=h("'".$v['preuve_paiement']."'")?>, '<?=$prenomNom?>')">
                <i class="fas fa-eye"></i>Voir
              </button>
              <?php else:?>
              <span style="font-size:.72rem;color:var(--t3);font-style:italic">—</span>
              <?php endif?>
            </td>
            <td>
              <div class="tbl-actions">
                <?php if($isAttente):?>
                <button class="tbl-btn tbl-btn-green"
                  onclick="openValiderModal(<?=$v['id']?>, '<?=$prenomNom?>', '<?=$montantFmt?>', '<?=h($v['tontine_nom'])?>', '<?=$ml?>')">
                  <i class="fas fa-check"></i>Valider
                </button>
                <button class="tbl-btn tbl-btn-red"
                  onclick="openRejetModal(<?=$v['id']?>, '<?=$prenomNom?>', '<?=$montantFmt?>', '<?=h($v['tontine_nom'])?>')">
                  <i class="fas fa-ban"></i>Rejeter
                </button>
                <?php else:?>
                <span style="font-size:.73rem;color:var(--t3);padding:.3rem .4rem">Traité</span>
                <?php endif?>
              </div>
            </td>
          </tr>
          <?php endforeach?>
          </tbody>
        </table>
      </div>
      <div id="emptyState" class="empty-state" style="display:none">
        <i class="fas fa-search"></i>
        <p>Aucun versement ne correspond à vos filtres.</p>
      </div>
      <div class="pg-bar">
        <span class="pg-info" id="pgInfoBot"></span>
        <div class="pg-btns" id="pgBtns"></div>
      </div>
    </div>

  </main>
</div><!-- /.main -->
</div><!-- /.shell -->

<script>
/* ════════════════════════════════════════
   THÈME & LANGUE
════════════════════════════════════════ */
let theme = localStorage.getItem('tt') || 'dark';
let lang  = localStorage.getItem('tl') || 'fr';
const LM  = {fr:{f:'🇫🇷',c:'FR'},en:{f:'🇬🇧',c:'EN'},es:{f:'🇪🇸',c:'ES'}};

function applyTheme(th) {
  theme = th; localStorage.setItem('tt', th);
  document.documentElement.setAttribute('data-theme', th);
  document.getElementById('themeIco').className = th === 'dark' ? 'fas fa-moon' : 'fas fa-sun';
}
function applyLang(l) {
  lang = l; localStorage.setItem('tl', l);
  const m = LM[l];
  document.getElementById('cFlag').textContent = m.f;
  document.getElementById('cCode').textContent = m.c;
  document.querySelectorAll('.lang-opt').forEach(o => o.classList.toggle('on', o.dataset.l === l));
}

/* ════ SIDEBAR ════ */
const sb = document.getElementById('sb');
let mini = localStorage.getItem('sb_mini') === '1';
function setSb(m) { mini=m; sb.classList.toggle('mini',m); localStorage.setItem('sb_mini',m?'1':'0'); }
setSb(mini);
document.getElementById('sbToggle').addEventListener('click', () => setSb(!mini));
function openSb() { sb.classList.add('mob-open'); document.getElementById('sbo').classList.add('show'); }
function closeSb(){ sb.classList.remove('mob-open'); document.getElementById('sbo').classList.remove('show'); }

/* ════ MODALS ════ */
function openModal(id)  { document.getElementById(id).classList.add('show'); document.body.style.overflow='hidden'; }
function closeModal(id) { document.getElementById(id).classList.remove('show'); document.body.style.overflow=''; }

// Logout
function openLogoutModal() {
  ['userDd','langDd'].forEach(id=>document.getElementById(id).classList.remove('open'));
  document.getElementById('userChip').classList.remove('open');
  openModal('logoutModal');
}
document.getElementById('cancelLogout').addEventListener('click', () => closeModal('logoutModal'));
document.getElementById('confirmLogout').addEventListener('click', function(){ this.classList.add('loading'); });

// Valider
function openValiderModal(id, nom, montant, tontine, mode) {
  document.getElementById('validerCotisId').value = id;
  document.getElementById('valider-info').innerHTML = `
    <div class="vic-row"><span>Membre</span><b>${nom}</b></div>
    <div class="vic-row"><span>Tontine</span><b>${tontine}</b></div>
    <div class="vic-row"><span>Mode</span><b>${mode}</b></div>
    <div class="vic-row" style="margin-top:.25rem;align-items:center">
      <span>Montant</span><span class="vic-amount">${montant} FCFA</span>
    </div>`;
  openModal('validerModal');
}
document.getElementById('cancelValider').addEventListener('click', () => closeModal('validerModal'));

// Rejeter
function openRejetModal(id, nom, montant, tontine) {
  document.getElementById('rejetCotisId').value = id;
  document.getElementById('rejetMotif').value   = '';
  document.getElementById('rejet-info').innerHTML = `
    <div class="vic-row"><span>Membre</span><b>${nom}</b></div>
    <div class="vic-row"><span>Tontine</span><b>${tontine}</b></div>
    <div class="vic-row" style="margin-top:.25rem;align-items:center">
      <span>Montant</span><span class="vic-amount" style="color:var(--orange)">${montant} FCFA</span>
    </div>`;
  openModal('rejetModal');
  setTimeout(() => document.getElementById('rejetMotif').focus(), 220);
}
document.getElementById('cancelRejet').addEventListener('click', () => closeModal('rejetModal'));

// Preuve
function showPreuve(url, nom) {
  document.getElementById('preuve-title').textContent = `Preuve — ${nom}`;
  const wrap = document.getElementById('preuve-content');
  const ext  = url.split('.').pop().toLowerCase();
  if (['jpg','jpeg','png','gif','webp','bmp'].includes(ext)) {
    wrap.innerHTML = `<img src="${url}" alt="Preuve de paiement" loading="lazy">`;
  } else if (ext === 'pdf') {
    wrap.innerHTML = `<iframe src="${url}" width="100%" height="420" style="border:none"></iframe>`;
  } else {
    wrap.innerHTML = `<div class="preuve-no-img"><i class="fas fa-file-alt"></i>Fichier non prévisualisable — téléchargez pour voir</div>`;
  }
  document.getElementById('preuve-download').href = url;
  openModal('preuveModal');
}

// Close on backdrop
['logoutModal','validerModal','rejetModal','preuveModal'].forEach(id => {
  document.getElementById(id).addEventListener('click', e => {
    if (e.target === document.getElementById(id)) closeModal(id);
  });
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    ['logoutModal','validerModal','rejetModal','preuveModal'].forEach(id => closeModal(id));
  }
});

/* ════ DROPDOWNS ════ */
document.getElementById('themeBtn').addEventListener('click', () => applyTheme(theme === 'dark' ? 'light' : 'dark'));
const lBtn = document.getElementById('langBtn'), lDd = document.getElementById('langDd');
lBtn.addEventListener('click', e => { e.stopPropagation(); lDd.classList.toggle('open'); });
document.querySelectorAll('.lang-opt').forEach(o => {
  o.addEventListener('click', () => { applyLang(o.dataset.l); lDd.classList.remove('open'); });
});
const userChip = document.getElementById('userChip'), userDd = document.getElementById('userDd');
userChip.addEventListener('click', e => {
  e.stopPropagation();
  const open = userDd.classList.toggle('open');
  userChip.classList.toggle('open', open);
  lDd.classList.remove('open');
});
document.addEventListener('click', () => {
  lDd.classList.remove('open');
  userDd.classList.remove('open');
  userChip.classList.remove('open');
});

/* ════ FILTER + PAGINATION ════ */
const PP = 12;
let currentPage = 1;
let sortCol = -1, sortDir = 1;

// Sync top search with toolbar search
document.getElementById('topSearch').addEventListener('input', function() {
  document.getElementById('tblQ').value = this.value;
  applyFilters();
});
document.getElementById('tblQ').addEventListener('input', function() {
  document.getElementById('topSearch').value = this.value;
  applyFilters();
});

function filterByStatus(status) {
  document.getElementById('tblSt').value = status;
  applyFilters();
  document.getElementById('page').scrollTo({ top: 0, behavior: 'smooth' });
}

function applyFilters() {
  currentPage = 1;
  renderTable();
  renderActiveFilters();
}

function getFilteredRows() {
  const q    = document.getElementById('tblQ').value.toLowerCase().trim();
  const st   = document.getElementById('tblSt').value;
  const ton  = document.getElementById('tblTon').value.toLowerCase();
  const mode = document.getElementById('tblMode').value;
  const date = document.getElementById('tblDate').value;

  return [...document.querySelectorAll('#versBody tr[data-search]')].filter(r => {
    const matchQ    = !q    || r.dataset.search.includes(q);
    const matchSt   = !st   || r.dataset.st   === st;
    const matchTon  = !ton  || r.dataset.ton.toLowerCase() === ton;
    const matchMode = !mode || r.dataset.mode === mode;
    const matchDate = !date || r.dataset.date === date;
    return matchQ && matchSt && matchTon && matchMode && matchDate;
  });
}

function renderTable() {
  const rows = getFilteredRows();
  const tot  = rows.length;
  const pages = Math.max(1, Math.ceil(tot / PP));
  if (currentPage > pages) currentPage = 1;
  const from = (currentPage - 1) * PP, to = from + PP;

  document.querySelectorAll('#versBody tr[data-search]').forEach(r => r.style.display = 'none');
  rows.forEach((r, i) => {
    if (i >= from && i < to) {
      r.style.display = '';
      if (!r.classList.contains('in')) {
        setTimeout(() => r.classList.add('in'), i * 30);
      }
    }
  });

  const info = tot ? `${from+1}–${Math.min(to,tot)} / ${tot} versement${tot>1?'s':''}` : 'Aucun résultat';
  document.getElementById('pgInfo').textContent    = info;
  document.getElementById('pgInfoBot').textContent = info;
  document.getElementById('emptyState').style.display = tot ? 'none' : 'block';
  renderPagination(pages);
}

function renderPagination(pages) {
  const pb = document.getElementById('pgBtns'); pb.innerHTML = '';
  if (pages <= 1) return;
  const mk = (txt, p, dis, on) => {
    const b = document.createElement('button');
    b.className = 'pg-btn' + (on ? ' on' : '');
    b.textContent = txt; b.disabled = dis;
    b.onclick = () => { currentPage = p; renderTable(); };
    return b;
  };
  pb.appendChild(mk('‹', currentPage-1, currentPage===1, false));
  const start = Math.max(1, currentPage-2), end = Math.min(pages, currentPage+2);
  if (start > 1) { pb.appendChild(mk('1',1,false,false)); if(start>2) pb.appendChild(Object.assign(document.createElement('span'),{textContent:'…',style:'padding:0 .3rem;color:var(--t3);font-size:.8rem'}));}
  for (let p = start; p <= end; p++) pb.appendChild(mk(p, p, false, p===currentPage));
  if (end < pages) { if(end<pages-1) pb.appendChild(Object.assign(document.createElement('span'),{textContent:'…',style:'padding:0 .3rem;color:var(--t3);font-size:.8rem'})); pb.appendChild(mk(pages,pages,false,false));}
  pb.appendChild(mk('›', currentPage+1, currentPage===pages, false));
}

/* Active filter chips */
function renderActiveFilters() {
  const fc = document.getElementById('activeFilters'); fc.innerHTML = '';
  const checks = [
    {id:'tblSt',  label: v => ({en_attente:'⏳ En attente',payee:'✅ Validé',retard:'❌ Rejeté'}[v]||v)},
    {id:'tblTon', label: v => '🏦 '+v},
    {id:'tblMode',label: v => ({especes:'💵 Espèces',orange_money:'🟠 Orange',mtn_money:'🟡 MTN',virement:'🏦 Virement'}[v]||v)},
    {id:'tblDate',label: v => '📅 '+v},
  ];
  checks.forEach(c => {
    const el = document.getElementById(c.id);
    if (!el.value) return;
    const chip = document.createElement('span');
    chip.className = 'filter-chip';
    chip.innerHTML = `${c.label(el.value)} <i class="fas fa-xmark" style="font-size:.6rem"></i>`;
    chip.onclick = () => { el.value = ''; applyFilters(); };
    fc.appendChild(chip);
  });
}

/* Sort */
function sortTable(col) {
  const ths = document.querySelectorAll('.dtbl th');
  ths.forEach(th => { th.classList.remove('sort-asc','sort-desc'); });
  if (sortCol === col) sortDir *= -1; else { sortCol = col; sortDir = 1; }
  ths[col].classList.add(sortDir===1?'sort-asc':'sort-desc');

  const tbody = document.getElementById('versBody');
  const rows  = [...tbody.querySelectorAll('tr[data-search]')];
  rows.sort((a, b) => {
    const av = a.querySelectorAll('td')[col]?.textContent.trim() || '';
    const bv = b.querySelectorAll('td')[col]?.textContent.trim() || '';
    const n  = parseFloat(av.replace(/\s/g,'')) - parseFloat(bv.replace(/\s/g,''));
    return (isNaN(n) ? av.localeCompare(bv,'fr') : n) * sortDir;
  });
  rows.forEach(r => tbody.appendChild(r));
  renderTable();
}

/* Export CSV */
function exportCSV() {
  const rows = getFilteredRows();
  const cols = ['Membre','Tontine','Montant','Mode','Date','Statut'];
  const lines = [cols.join(';')];
  rows.forEach(r => {
    const tds = r.querySelectorAll('td');
    lines.push([
      tds[0]?.textContent.trim().replace(/\n.*/,''),
      tds[1]?.textContent.trim(),
      tds[2]?.textContent.trim().split('\n')[0],
      tds[3]?.textContent.trim(),
      tds[4]?.textContent.trim().replace(/\n.*/,''),
      tds[5]?.textContent.trim().split('\n')[0],
    ].map(v=>`"${(v||'').replace(/"/g,'""')}"`).join(';'));
  });
  const blob = new Blob(['\uFEFF'+lines.join('\n')], {type:'text/csv;charset=utf-8'});
  const a = Object.assign(document.createElement('a'), {
    href: URL.createObjectURL(blob),
    download: `versements_${new Date().toISOString().slice(0,10)}.csv`
  });
  document.body.appendChild(a); a.click(); a.remove();
  showToast('Export CSV téléchargé', 'success');
}

/* ════ COUNTERS ════ */
function animateCounters() {
  document.querySelectorAll('[data-count]').forEach(el => {
    const target = parseInt(el.dataset.count, 10);
    const dur = 900, t0 = performance.now();
    const tick = now => {
      const p = Math.min((now - t0) / dur, 1), e = 1 - Math.pow(1-p, 3);
      el.textContent = Math.round(e * target).toLocaleString('fr-FR');
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });
  document.querySelectorAll('[data-currency]').forEach(el => {
    const target = parseFloat(el.dataset.currency);
    const dur = 1100, t0 = performance.now();
    const tick = now => {
      const p = Math.min((now - t0) / dur, 1), e = 1 - Math.pow(1-p, 3);
      const v = Math.round(e * target);
      el.textContent = v >= 1000000
        ? (v/1000000).toFixed(1).replace('.',',')+' M FCFA'
        : v.toLocaleString('fr-FR') + ' FCFA';
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });
}

/* ════ REVEAL ════ */
function reveal() {
  document.querySelectorAll('.stat-card').forEach((el,i) => setTimeout(()=>el.classList.add('in'), 80 + i*65));
}

/* ════ TOAST ════ */
function showToast(text, type='success') {
  const icons = {success:'fas fa-check-circle', error:'fas fa-times-circle'};
  const tc = document.getElementById('toast-container');
  const t  = document.createElement('div');
  t.className = `toast-msg ${type}`;
  t.innerHTML = `<i class="${icons[type]||icons.success}" style="font-size:1rem;flex-shrink:0;color:${type==='success'?'var(--green)':'var(--red)'}"></i><span>${text}</span>`;
  tc.appendChild(t);
  setTimeout(() => { t.classList.add('out'); setTimeout(()=>t.remove(), 320); }, 4500);
}

/* Flash PHP */
const flash = document.getElementById('php-flash');
if (flash) {
  showToast(flash.dataset.text, flash.dataset.type === 'success' ? 'success' : 'error');
  flash.remove();
}

/* ════ INIT ════ */
window.addEventListener('load', () => {
  applyTheme(theme);
  applyLang(lang);
  document.getElementById('loader').classList.add('out');
  reveal();
  animateCounters();
  renderTable();

  // Check URL param for pre-filter
  const sp = new URLSearchParams(location.search);
  if (sp.get('status')) {
    document.getElementById('tblSt').value = sp.get('status');
    applyFilters();
  }
});
</script>
</body>
</html>