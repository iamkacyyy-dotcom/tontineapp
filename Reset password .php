<?php
// ═══════════════════════════════════════════════════════════
//  reset_password.php  —  Demande de réinitialisation
//  Deux modes : reset classique (lien) ou lien magique (OTP)
// ═══════════════════════════════════════════════════════════
session_start();
require_once 'db.php';
require_once 'mailer.php';

if (!empty($_SESSION['user'])) {
    header('Location: ' . ($_SESSION['user']['role'] === 'admin' ? 'index.php' : 'dashboard_membre.php'));
    exit;
}

$step    = 'form';   // form | sent
$error   = '';
$mode    = 'reset';  // reset | magic

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $mode  = $_POST['mode'] === 'magic' ? 'magic' : 'reset';
    $db    = getDB();

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Veuillez saisir une adresse email valide.';
    } else {
        // Chercher l'utilisateur
        $stmt = $db->prepare("
            SELECT u.id AS user_id, u.email, u.role,
                   m.nom, m.prenom, m.statut
            FROM   users u
            JOIN   membres m ON m.id = u.membre_id
            WHERE  u.email = ?
            LIMIT  1
        ");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // On répond toujours "envoyé" même si l'email n'existe pas (anti-énumération)
        if ($user && $user['statut'] === 'actif') {
            // Expiration : 1h pour reset, 15 min pour magic
            $expiry  = $mode === 'magic' ? '+15 minutes' : '+1 hour';
            $expires = date('Y-m-d H:i:s', strtotime($expiry));
            $token   = bin2hex(random_bytes(48));   // 96 chars hex
            $ip      = $_SERVER['REMOTE_ADDR'] ?? null;

            // Invalider les anciens tokens du même type pour cet utilisateur
            $stmt2 = $db->prepare("
                UPDATE password_reset_tokens
                SET used = 1
                WHERE user_id = ? AND type = ? AND used = 0
            ");
            $stmt2->bind_param('is', $user['user_id'], $mode);
            $stmt2->execute();
            $stmt2->close();

            // Insérer le nouveau token
            $stmt3 = $db->prepare("
                INSERT INTO password_reset_tokens (user_id, token, type, expires_at, ip)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt3->bind_param('issss', $user['user_id'], $token, $mode, $expires, $ip);
            $stmt3->execute();
            $stmt3->close();

            // Envoyer l'email selon le mode
            if ($mode === 'magic') {
                sendMagicLinkEmail($user, $token);
            } else {
                sendPasswordResetEmail($user, $token);
            }
        }

        $step = 'sent';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Réinitialisation — TontineApp</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
@import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Fraunces:ital,opsz,wght@0,9..144,700;1,9..144,400&display=swap');

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
  --ink: #060a12; --dark: #0c1221; --surface: #f7f8fc;
  --gold: #f0b429; --blue: #3b82f6; --green: #10b981;
  --danger: #ef4444; --purple: #a78bfa;
  --text: #0f172a; --muted: #64748b; --border: #e4e9f2;
  --ease: cubic-bezier(.4,0,.2,1); --dur: .28s;
}
html, body { height: 100%; font-family: 'Outfit', sans-serif; background: var(--dark); display: grid; place-items: center; padding: 1rem; }

/* ── Carte centrale ── */
.card {
  width: 100%;
  max-width: 440px;
  background: var(--surface);
  border-radius: 20px;
  overflow: hidden;
  box-shadow: 0 24px 64px rgba(0,0,0,.45);
  animation: popIn .5s cubic-bezier(.22,1,.36,1) both;
}
@keyframes popIn { from { opacity:0; transform:scale(.96) translateY(16px); } to { opacity:1; transform:none; } }

/* ── En-tête ── */
.card-head {
  background: linear-gradient(135deg, var(--ink) 0%, #0f1f38 100%);
  padding: 2rem 2.25rem 1.75rem;
  position: relative;
  overflow: hidden;
}
.card-head::before {
  content: '';
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(240,180,41,.05) 1px, transparent 1px),
                    linear-gradient(90deg, rgba(240,180,41,.05) 1px, transparent 1px);
  background-size: 36px 36px;
}
.head-logo {
  display: flex;
  align-items: center;
  gap: .65rem;
  margin-bottom: 1.5rem;
  position: relative;
  z-index: 1;
}
.head-logo-ico {
  width: 38px; height: 38px;
  background: linear-gradient(135deg, var(--gold), #f97316);
  border-radius: 10px;
  display: grid; place-items: center;
  font-size: 1rem;
  box-shadow: 0 6px 18px rgba(240,180,41,.3);
}
.head-logo-name {
  font-family: 'Fraunces', serif;
  font-size: 1rem;
  font-weight: 700;
  color: #fff;
}
.head-icon {
  width: 56px; height: 56px;
  border-radius: 14px;
  display: grid; place-items: center;
  font-size: 1.4rem;
  margin-bottom: 1rem;
  position: relative;
  z-index: 1;
}
.head-icon.blue   { background: rgba(59,130,246,.2); color: var(--blue); }
.head-icon.green  { background: rgba(16,185,129,.2); color: var(--green); }
.head-icon.purple { background: rgba(167,139,250,.2); color: var(--purple); }
.card-head h1 {
  font-family: 'Fraunces', serif;
  font-size: 1.55rem;
  font-weight: 700;
  color: #fff;
  letter-spacing: -.04em;
  line-height: 1.15;
  position: relative;
  z-index: 1;
  margin-bottom: .35rem;
}
.card-head p {
  color: rgba(226,232,244,.55);
  font-size: .87rem;
  line-height: 1.6;
  position: relative;
  z-index: 1;
}

/* ── Corps ── */
.card-body { padding: 2rem 2.25rem; }

/* ── Alerte ── */
.alert {
  display: flex;
  align-items: flex-start;
  gap: .6rem;
  border-radius: 9px;
  padding: .78rem 1rem;
  margin-bottom: 1.2rem;
  font-size: .84rem;
  animation: shakeX .4s ease;
}
.alert.err  { background: #fff5f5; border: 1px solid #fecaca; border-left: 3px solid var(--danger); color: #7f1d1d; }
.alert.ok   { background: #f0fdf4; border: 1px solid #bbf7d0; border-left: 3px solid var(--green); color: #166534; }
@keyframes shakeX { 0%,100%{transform:translateX(0)} 20%,60%{transform:translateX(-5px)} 40%,80%{transform:translateX(5px)} }

/* ── Sélecteur de mode ── */
.mode-tabs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  background: #edf0f7;
  border-radius: 10px;
  padding: 4px;
  margin-bottom: 1.5rem;
  gap: 3px;
}
.mtab {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: .2rem;
  padding: .7rem .5rem;
  border-radius: 7px;
  font-size: .79rem;
  font-weight: 600;
  cursor: pointer;
  border: none;
  background: transparent;
  color: var(--muted);
  font-family: 'Outfit', sans-serif;
  transition: all var(--dur) var(--ease);
  line-height: 1.3;
}
.mtab i { font-size: 1rem; margin-bottom: .15rem; }
.mtab small { font-size: .68rem; font-weight: 400; opacity: .75; }
.mtab.on {
  background: #fff;
  color: var(--text);
  box-shadow: 0 2px 8px rgba(0,0,0,.09);
}
.mtab.on.blue-tab { color: var(--blue); }
.mtab.on.purple-tab { color: #7c3aed; }

/* ── Info mode ── */
.mode-info {
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  border-radius: 9px;
  padding: .75rem 1rem;
  font-size: .82rem;
  color: #1e3a5f;
  line-height: 1.6;
  margin-bottom: 1.3rem;
  transition: all var(--dur) var(--ease);
}
.mode-info.purple { background: #f5f3ff; border-color: #ddd6fe; color: #3b0764; }

/* ── Champs ── */
.fg { margin-bottom: 1.1rem; }
.flabel { display: block; font-size: .74rem; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: var(--muted); margin-bottom: .4rem; }
.fw { position: relative; }
.fw .fi { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--muted); font-size: .88rem; pointer-events: none; transition: color var(--dur); }
.fw input {
  width: 100%;
  padding: .73rem 1rem .73rem 2.5rem;
  border: 1.5px solid var(--border);
  border-radius: 10px;
  font-family: 'Outfit', sans-serif;
  font-size: .92rem;
  color: var(--text);
  background: #fff;
  outline: none;
  transition: border-color var(--dur), box-shadow var(--dur);
}
.fw input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(59,130,246,.12); }
.fw:focus-within .fi { color: var(--blue); }

/* ── Bouton ── */
.btn {
  width: 100%;
  padding: .84rem;
  border: none;
  border-radius: 10px;
  font-family: 'Outfit', sans-serif;
  font-size: .94rem;
  font-weight: 700;
  cursor: pointer;
  transition: transform var(--dur) var(--ease), box-shadow var(--dur) var(--ease), opacity var(--dur);
}
.btn:hover:not(:disabled) { transform: translateY(-2px); }
.btn:disabled { opacity: .65; cursor: not-allowed; }
.btn-dark {
  background: linear-gradient(135deg, var(--ink), #1a2540);
  color: #fff;
  box-shadow: 0 4px 18px rgba(6,10,18,.22);
}
.btn-dark:hover:not(:disabled) { box-shadow: 0 8px 28px rgba(6,10,18,.32); }

.spinner {
  display: none;
  width: 16px; height: 16px;
  border: 2px solid rgba(255,255,255,.3);
  border-top-color: #fff;
  border-radius: 50%;
  animation: spin .65s linear infinite;
  vertical-align: middle;
  margin-right: 6px;
}
.btn.loading .spinner { display: inline-block; }
@keyframes spin { to { transform:rotate(360deg); } }

/* ── État "envoyé" ── */
.sent-icon {
  width: 64px; height: 64px;
  background: var(--green);
  border-radius: 50%;
  display: grid; place-items: center;
  font-size: 1.5rem;
  color: #fff;
  margin: 0 auto 1.25rem;
  box-shadow: 0 8px 24px rgba(16,185,129,.35);
  animation: bounceIn .6s cubic-bezier(.34,1.56,.64,1) both;
}
@keyframes bounceIn { from { opacity:0; transform:scale(.5); } to { opacity:1; transform:scale(1); } }
.sent-title { font-family: 'Fraunces', serif; font-size: 1.35rem; font-weight: 700; color: var(--text); text-align: center; letter-spacing: -.03em; margin-bottom: .5rem; }
.sent-sub   { color: var(--muted); font-size: .86rem; text-align: center; line-height: 1.65; margin-bottom: 1.5rem; }
.sent-warning {
  background: #fff8e1;
  border: 1px solid #fde68a;
  border-radius: 9px;
  padding: .75rem 1rem;
  font-size: .82rem;
  color: #92600a;
  text-align: center;
  margin-bottom: 1.4rem;
}

/* ── Lien retour ── */
.back-link {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: .4rem;
  font-size: .83rem;
  color: var(--muted);
  text-decoration: none;
  margin-top: 1.1rem;
  transition: color var(--dur);
}
.back-link:hover { color: var(--text); }
</style>
</head>
<body>

<div class="card">
  <!-- En-tête -->
  <div class="card-head">
    <div class="head-logo">
      <div class="head-logo-ico">🪙</div>
      <span class="head-logo-name">TontineApp</span>
    </div>
    <?php if ($step === 'form'): ?>
    <div class="head-icon blue"><i class="fas fa-key"></i></div>
    <h1>Accès oublié ?</h1>
    <p>Récupérez votre compte via un lien de réinitialisation ou une connexion instantanée.</p>
    <?php else: ?>
    <div class="head-icon green"><i class="fas fa-paper-plane"></i></div>
    <h1>Email envoyé !</h1>
    <p>Vérifiez votre boîte de réception (et les spams).</p>
    <?php endif; ?>
  </div>

  <div class="card-body">

    <?php if ($step === 'form'): ?>

      <!-- Erreur -->
      <?php if ($error): ?>
      <div class="alert err">
        <i class="fas fa-circle-exclamation"></i>
        <span><?= htmlspecialchars($error) ?></span>
      </div>
      <?php endif; ?>

      <!-- Sélecteur de mode -->
      <div class="mode-tabs">
        <button type="button" class="mtab blue-tab on" id="tabReset" onclick="setMode('reset')">
          <i class="fas fa-lock-open"></i>
          Changer le mot de passe
          <small>Lien valide 1 heure</small>
        </button>
        <button type="button" class="mtab purple-tab" id="tabMagic" onclick="setMode('magic')">
          <i class="fas fa-wand-magic-sparkles"></i>
          Connexion magique
          <small>Lien valide 15 minutes</small>
        </button>
      </div>

      <!-- Info contextuelle -->
      <div class="mode-info" id="modeInfo">
        <i class="fas fa-info-circle"></i>
        Vous recevrez un email avec un lien sécurisé pour définir un nouveau mot de passe.
      </div>

      <!-- Formulaire -->
      <form method="POST" id="resetForm" novalidate>
        <input type="hidden" name="mode" id="modeHidden" value="reset">

        <div class="fg">
          <label class="flabel" for="email">Adresse email du compte</label>
          <div class="fw">
            <input type="email" id="email" name="email"
                   placeholder="votre@email.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                   required autocomplete="email">
            <i class="fas fa-envelope fi"></i>
          </div>
        </div>

        <button type="submit" class="btn btn-dark" id="submitBtn">
          <span class="spinner"></span>
          <span class="btxt" id="btnTxt"><i class="fas fa-paper-plane"></i> Envoyer le lien</span>
        </button>
      </form>

    <?php else: ?>

      <!-- État envoyé -->
      <div class="sent-icon"><i class="fas fa-check"></i></div>
      <div class="sent-title">Vérifiez votre email</div>
      <div class="sent-sub">
        Si <strong><?= htmlspecialchars($_POST['email'] ?? 'cet email') ?></strong> est associé à un compte actif,
        vous recevrez un email d'ici quelques secondes.
      </div>
      <div class="sent-warning">
        <i class="fas fa-triangle-exclamation"></i>
        <?= $mode === 'magic'
            ? 'Le lien magique expire dans <strong>15 minutes</strong> et ne peut être utilisé qu\'une seule fois.'
            : 'Le lien de réinitialisation expire dans <strong>1 heure</strong>.' ?>
      </div>
      <a href="reset_password.php" class="btn btn-dark" style="display:block;text-align:center;text-decoration:none;padding:.82rem">
        <i class="fas fa-redo"></i> Renvoyer un email
      </a>

    <?php endif; ?>

    <a href="login.php" class="back-link">
      <i class="fas fa-arrow-left"></i> Retour à la connexion
    </a>

  </div>
</div>

<script>
function setMode(mode) {
  const isM = mode === 'magic';
  document.getElementById('tabReset').classList.toggle('on', !isM);
  document.getElementById('tabMagic').classList.toggle('on', isM);
  document.getElementById('modeHidden').value = mode;

  const info = document.getElementById('modeInfo');
  if (isM) {
    info.className = 'mode-info purple';
    info.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Vous recevrez un lien de connexion instantanée, sans saisir de mot de passe. Valide 15 min, usage unique.';
    document.getElementById('btnTxt').innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Envoyer le lien magique';
  } else {
    info.className = 'mode-info';
    info.innerHTML = '<i class="fas fa-info-circle"></i> Vous recevrez un email avec un lien sécurisé pour définir un nouveau mot de passe.';
    document.getElementById('btnTxt').innerHTML = '<i class="fas fa-paper-plane"></i> Envoyer le lien';
  }
}

document.getElementById('resetForm').addEventListener('submit', function(e) {
  const em = document.getElementById('email').value.trim();
  if (!em) { e.preventDefault(); return; }
  const btn = document.getElementById('submitBtn');
  btn.classList.add('loading');
  btn.disabled = true;
});
</script>
</body>
</html>