<?php
// ═══════════════════════════════════════════════════════════
//  reset_confirm.php  —  Confirmation du token
//
//  ?token=xxx&type=magic  → connexion instantanée
//  ?token=xxx&type=reset  → formulaire nouveau mot de passe
// ═══════════════════════════════════════════════════════════
session_start();
require_once 'db.php';
require_once 'mailer.php';

$token  = trim($_GET['token']  ?? ($_POST['token'] ?? ''));
$type   = ($_GET['type'] ?? ($_POST['type'] ?? '')) === 'magic' ? 'magic' : 'reset';
$db     = getDB();
$error  = '';
$step   = 'verify';  // verify | form | done | invalid

// ── Valider le token ───────────────────────────────────────
$tokenRow = null;
$userData = null;

if ($token) {
    $stmt = $db->prepare("
        SELECT t.id, t.user_id, t.type, t.expires_at, t.used,
               u.email, u.role,
               m.nom, m.prenom, m.statut, u.membre_id
        FROM   password_reset_tokens t
        JOIN   users   u ON u.id = t.user_id
        JOIN   membres m ON m.id = u.membre_id
        WHERE  t.token = ?
        LIMIT  1
    ");
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        $step = 'invalid'; $error = 'Lien invalide ou déjà utilisé.';
    } elseif ($row['used']) {
        $step = 'invalid'; $error = 'Ce lien a déjà été utilisé.';
    } elseif (strtotime($row['expires_at']) < time()) {
        $step = 'invalid'; $error = 'Ce lien a expiré. Veuillez en demander un nouveau.';
    } elseif ($row['type'] !== $type) {
        $step = 'invalid'; $error = 'Lien invalide.';
    } elseif ($row['statut'] !== 'actif') {
        $step = 'invalid'; $error = 'Votre compte est désactivé.';
    } else {
        $tokenRow = $row;
        $userData = $row;

        // ══ MAGIC LINK : connexion directe ══════════════════
        if ($type === 'magic') {
            // Invalider le token immédiatement
            $db->query("UPDATE password_reset_tokens SET used = 1 WHERE id = {$row['id']}");

            // Créer la session
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'        => (int)$row['user_id'],
                'membre_id' => (int)$row['membre_id'],
                'nom'       => $row['nom'],
                'prenom'    => $row['prenom'],
                'email'     => $row['email'],
                'role'      => $row['role'],
            ];

            // Mettre à jour last_login
            $db->query("UPDATE users SET last_login = NOW() WHERE id = " . (int)$row['user_id']);

            // Envoyer alerte email (silencieux)
            @sendLoginAlert([
                'prenom' => $row['prenom'],
                'nom'    => $row['nom'],
                'email'  => $row['email'],
                'role'   => $row['role'],
            ]);

            // Redirection
            header('Location: ' . ($row['role'] === 'admin' ? 'index.php' : 'dashboard_membre.php'));
            exit;
        }

        // ══ RESET : afficher le formulaire ══════════════════
        $step = 'form';
    }
}

// ── Traitement POST (nouveau mot de passe) ─────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step !== 'invalid') {
    $pw1 = $_POST['password']  ?? '';
    $pw2 = $_POST['password2'] ?? '';

    if (strlen($pw1) < 8) {
        $error = 'Le mot de passe doit contenir au moins 8 caractères.';
        $step  = 'form';
    } elseif ($pw1 !== $pw2) {
        $error = 'Les mots de passe ne correspondent pas.';
        $step  = 'form';
    } elseif ($tokenRow) {
        $hash = password_hash($pw1, PASSWORD_BCRYPT, ['cost' => 12]);

        // Mettre à jour le mot de passe
        $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmt->bind_param('si', $hash, $tokenRow['user_id']);
        $stmt->execute();
        $stmt->close();

        // Invalider le token
        $db->query("UPDATE password_reset_tokens SET used = 1 WHERE id = {$tokenRow['id']}");

        $step = 'done';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>
  <?= $step === 'form' ? 'Nouveau mot de passe' : ($step === 'done' ? 'Mot de passe modifié' : 'Lien invalide') ?> — TontineApp
</title>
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

.card {
  width: 100%;
  max-width: 420px;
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
  display: flex; align-items: center; gap: .65rem;
  margin-bottom: 1.5rem; position: relative; z-index: 1;
}
.head-logo-ico {
  width: 36px; height: 36px;
  background: linear-gradient(135deg, var(--gold), #f97316);
  border-radius: 10px;
  display: grid; place-items: center;
  font-size: .95rem;
  box-shadow: 0 5px 14px rgba(240,180,41,.28);
}
.head-logo-name { font-family: 'Fraunces', serif; font-size: 1rem; font-weight: 700; color: #fff; }
.head-icon {
  width: 54px; height: 54px;
  border-radius: 14px;
  display: grid; place-items: center;
  font-size: 1.35rem;
  margin-bottom: 1rem;
  position: relative; z-index: 1;
}
.head-icon.blue   { background: rgba(59,130,246,.2); color: var(--blue); }
.head-icon.green  { background: rgba(16,185,129,.2); color: var(--green); }
.head-icon.red    { background: rgba(239,68,68,.2);  color: var(--danger); }
.card-head h1 {
  font-family: 'Fraunces', serif;
  font-size: 1.5rem;
  font-weight: 700;
  color: #fff;
  letter-spacing: -.04em;
  line-height: 1.15;
  position: relative; z-index: 1;
  margin-bottom: .3rem;
}
.card-head p { color: rgba(226,232,244,.55); font-size: .86rem; line-height: 1.6; position: relative; z-index: 1; }

/* ── Corps ── */
.card-body { padding: 2rem 2.25rem; }

/* ── Alerte ── */
.alert {
  display: flex; align-items: flex-start; gap: .6rem;
  border-radius: 9px; padding: .78rem 1rem;
  margin-bottom: 1.2rem; font-size: .84rem;
}
.alert.err { background: #fff5f5; border: 1px solid #fecaca; border-left: 3px solid var(--danger); color: #7f1d1d; }
.alert.ok  { background: #f0fdf4; border: 1px solid #bbf7d0; border-left: 3px solid var(--green); color: #166534; }

/* ── Champs ── */
.fg { margin-bottom: 1rem; }
.flabel { display: block; font-size: .74rem; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: var(--muted); margin-bottom: .4rem; }
.fw { position: relative; }
.fw .fi { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--muted); font-size: .86rem; pointer-events: none; transition: color var(--dur); }
.fw input {
  width: 100%;
  padding: .72rem 2.6rem .72rem 2.5rem;
  border: 1.5px solid var(--border);
  border-radius: 10px;
  font-family: 'Outfit', sans-serif;
  font-size: .91rem;
  color: var(--text);
  background: #fff;
  outline: none;
  transition: border-color var(--dur), box-shadow var(--dur);
}
.fw input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(59,130,246,.12); }
.fw:focus-within .fi { color: var(--blue); }
.fw input.invalid { border-color: var(--danger); }
.fw input.invalid:focus { box-shadow: 0 0 0 3px rgba(239,68,68,.1); }
.pw-toggle {
  position: absolute; right: 11px; top: 50%; transform: translateY(-50%);
  background: none; border: none; color: var(--muted); cursor: pointer;
  font-size: .84rem; padding: 4px; transition: color var(--dur);
}
.pw-toggle:hover { color: var(--blue); }

/* ── Indicateur de force ── */
.strength-bar {
  height: 4px;
  border-radius: 2px;
  background: #e4e9f2;
  margin-top: .45rem;
  overflow: hidden;
  position: relative;
}
.strength-fill {
  height: 100%;
  border-radius: 2px;
  width: 0%;
  transition: width .35s var(--ease), background .35s;
}
.strength-txt { font-size: .71rem; color: var(--muted); margin-top: .25rem; }

/* ── Bouton ── */
.btn {
  width: 100%;
  padding: .83rem;
  border: none;
  border-radius: 10px;
  font-family: 'Outfit', sans-serif;
  font-size: .94rem;
  font-weight: 700;
  cursor: pointer;
  transition: transform var(--dur) var(--ease), box-shadow var(--dur) var(--ease), opacity var(--dur);
  display: flex; align-items: center; justify-content: center; gap: .45rem;
}
.btn:hover:not(:disabled) { transform: translateY(-2px); }
.btn:disabled { opacity: .65; cursor: not-allowed; }
.btn-dark { background: linear-gradient(135deg, var(--ink), #1a2540); color: #fff; box-shadow: 0 4px 18px rgba(6,10,18,.22); }
.btn-dark:hover:not(:disabled) { box-shadow: 0 8px 28px rgba(6,10,18,.32); }
.btn-green { background: linear-gradient(135deg, var(--green), #059669); color: #fff; box-shadow: 0 4px 18px rgba(16,185,129,.3); }

.spinner { width: 16px; height: 16px; border: 2px solid rgba(255,255,255,.3); border-top-color: #fff; border-radius: 50%; animation: spin .65s linear infinite; display: none; }
.btn.loading .spinner { display: block; }
.btn.loading .btxt { opacity: .75; }
@keyframes spin { to { transform:rotate(360deg); } }

/* ── État succès ── */
.success-ico {
  width: 66px; height: 66px;
  background: var(--green);
  border-radius: 50%;
  display: grid; place-items: center;
  font-size: 1.5rem; color: #fff;
  margin: 0 auto 1.25rem;
  box-shadow: 0 8px 24px rgba(16,185,129,.35);
  animation: bounceIn .6s cubic-bezier(.34,1.56,.64,1) both;
}
@keyframes bounceIn { from { opacity:0; transform:scale(.5); } to { opacity:1; transform:scale(1); } }
.success-title { font-family: 'Fraunces', serif; font-size: 1.3rem; font-weight: 700; color: var(--text); text-align: center; letter-spacing: -.03em; margin-bottom: .45rem; }
.success-sub { color: var(--muted); font-size: .85rem; text-align: center; line-height: 1.65; margin-bottom: 1.5rem; }

/* ── État invalide ── */
.invalid-ico {
  width: 66px; height: 66px;
  background: var(--danger);
  border-radius: 50%;
  display: grid; place-items: center;
  font-size: 1.5rem; color: #fff;
  margin: 0 auto 1.25rem;
  box-shadow: 0 8px 24px rgba(239,68,68,.3);
  animation: bounceIn .6s cubic-bezier(.34,1.56,.64,1) both;
}
.invalid-title { font-family: 'Fraunces', serif; font-size: 1.3rem; font-weight: 700; color: var(--text); text-align: center; letter-spacing: -.03em; margin-bottom: .45rem; }
.invalid-sub { color: var(--muted); font-size: .85rem; text-align: center; line-height: 1.65; margin-bottom: 1.5rem; }

/* ── Lien retour ── */
.back { display: flex; align-items: center; justify-content: center; gap: .4rem; font-size: .82rem; color: var(--muted); text-decoration: none; margin-top: 1.1rem; transition: color var(--dur); }
.back:hover { color: var(--text); }
</style>
</head>
<body>
<div class="card">
  <div class="card-head">
    <div class="head-logo">
      <div class="head-logo-ico">🪙</div>
      <span class="head-logo-name">TontineApp</span>
    </div>

    <?php if ($step === 'form'): ?>
      <div class="head-icon blue"><i class="fas fa-lock"></i></div>
      <h1>Nouveau mot de passe</h1>
      <p>Bonjour <strong style="color:rgba(226,232,244,.85)"><?= htmlspecialchars($userData['prenom'] . ' ' . $userData['nom']) ?></strong>. Choisissez un mot de passe sécurisé.</p>
    <?php elseif ($step === 'done'): ?>
      <div class="head-icon green"><i class="fas fa-check"></i></div>
      <h1>Mot de passe modifié</h1>
      <p>Votre mot de passe a été mis à jour avec succès.</p>
    <?php else: ?>
      <div class="head-icon red"><i class="fas fa-triangle-exclamation"></i></div>
      <h1>Lien invalide</h1>
      <p>Ce lien de récupération n'est plus disponible.</p>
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

      <form method="POST" id="pwForm" novalidate>
        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
        <input type="hidden" name="type"  value="reset">

        <div class="fg">
          <label class="flabel" for="password">Nouveau mot de passe</label>
          <div class="fw">
            <input type="password" id="password" name="password"
                   placeholder="Min. 8 caractères" required minlength="8"
                   oninput="checkStrength(this.value)">
            <i class="fas fa-lock fi"></i>
            <button type="button" class="pw-toggle" onclick="tp('password','ic1')">
              <i class="fas fa-eye" id="ic1"></i>
            </button>
          </div>
          <!-- Barre de force -->
          <div class="strength-bar">
            <div class="strength-fill" id="sBar"></div>
          </div>
          <div class="strength-txt" id="sTxt">Entrez un mot de passe</div>
        </div>

        <div class="fg">
          <label class="flabel" for="password2">Confirmer le mot de passe</label>
          <div class="fw">
            <input type="password" id="password2" name="password2"
                   placeholder="Répétez le mot de passe" required
                   oninput="checkMatch()">
            <i class="fas fa-lock-open fi"></i>
            <button type="button" class="pw-toggle" onclick="tp('password2','ic2')">
              <i class="fas fa-eye" id="ic2"></i>
            </button>
          </div>
          <div class="strength-txt" id="matchTxt"></div>
        </div>

        <button type="submit" class="btn btn-dark" id="submitBtn">
          <span class="spinner"></span>
          <span class="btxt"><i class="fas fa-save"></i> Enregistrer le nouveau mot de passe</span>
        </button>
      </form>

    <?php elseif ($step === 'done'): ?>

      <div class="success-ico"><i class="fas fa-check"></i></div>
      <div class="success-title">Mot de passe mis à jour !</div>
      <div class="success-sub">
        Votre nouveau mot de passe est actif. Connectez-vous dès maintenant.
      </div>
      <a href="login.php" class="btn btn-green" style="text-decoration:none">
        <i class="fas fa-arrow-right-to-bracket"></i> Se connecter
      </a>

    <?php else: ?>

      <!-- Lien invalide / expiré -->
      <div class="invalid-ico"><i class="fas fa-xmark"></i></div>
      <div class="invalid-title">Lien non disponible</div>
      <div class="invalid-sub"><?= htmlspecialchars($error) ?></div>
      <a href="reset_password.php" class="btn btn-dark" style="text-decoration:none">
        <i class="fas fa-redo"></i> Faire une nouvelle demande
      </a>

    <?php endif; ?>

    <a href="login.php" class="back">
      <i class="fas fa-arrow-left"></i> Retour à la connexion
    </a>
  </div>
</div>

<script>
/* ── Afficher / masquer ── */
function tp(id, icoId) {
  const inp = document.getElementById(id);
  const ico = document.getElementById(icoId);
  inp.type = inp.type === 'password' ? 'text' : 'password';
  ico.className = inp.type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
}

/* ── Indicateur de force ── */
function checkStrength(val) {
  const bar = document.getElementById('sBar');
  const txt = document.getElementById('sTxt');
  let score = 0;
  if (val.length >= 8)  score++;
  if (val.length >= 12) score++;
  if (/[A-Z]/.test(val)) score++;
  if (/[0-9]/.test(val)) score++;
  if (/[^A-Za-z0-9]/.test(val)) score++;

  const levels = [
    { pct: '0%',   bg: '#e4e9f2', lbl: '' },
    { pct: '25%',  bg: '#ef4444', lbl: '🔴 Très faible' },
    { pct: '45%',  bg: '#f97316', lbl: '🟠 Faible' },
    { pct: '65%',  bg: '#f0b429', lbl: '🟡 Moyen' },
    { pct: '85%',  bg: '#10b981', lbl: '🟢 Fort' },
    { pct: '100%', bg: '#059669', lbl: '✅ Très fort' },
  ];
  const l = levels[Math.min(score, 5)];
  bar.style.width      = l.pct;
  bar.style.background = l.bg;
  txt.textContent      = l.lbl;
}

/* ── Correspondance ── */
function checkMatch() {
  const p1  = document.getElementById('password').value;
  const p2  = document.getElementById('password2').value;
  const txt = document.getElementById('matchTxt');
  const inp = document.getElementById('password2');
  if (!p2) { txt.textContent = ''; inp.classList.remove('invalid'); return; }
  if (p1 === p2) { txt.textContent = '✅ Les mots de passe correspondent'; txt.style.color = '#10b981'; inp.classList.remove('invalid'); }
  else           { txt.textContent = '❌ Ne correspondent pas'; txt.style.color = '#ef4444'; inp.classList.add('invalid'); }
}

/* ── Submit ── */
<?php if ($step === 'form'): ?>
document.getElementById('pwForm').addEventListener('submit', function(e) {
  const p1 = document.getElementById('password').value;
  const p2 = document.getElementById('password2').value;
  if (p1.length < 8 || p1 !== p2) { e.preventDefault(); return; }
  const btn = document.getElementById('submitBtn');
  btn.classList.add('loading');
  btn.disabled = true;
});
<?php endif; ?>
</script>
</body>
</html>