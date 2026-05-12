<?php
// ═══════════════════════════════════════════════════════════════════════════
//  mailer.php  —  Envoi d'emails via PHPMailer (SMTP)
//
//  INSTALLATION PHPMailer :
//    composer require phpmailer/phpmailer
//  OU télécharger manuellement : https://github.com/PHPMailer/PHPMailer
//  et placer les fichiers dans un dossier /phpmailer/
// ═══════════════════════════════════════════════════════════════════════════

// ──────────────────────────────────────────────────────────────────────────
//  ⚙️  CONFIGURATION — À MODIFIER selon votre hébergeur
// ──────────────────────────────────────────────────────────────────────────
define('MAIL_SMTP_HOST',     'smtp.gmail.com');            // smtp.gmail.com | ssl0.ovh.net | etc.
define('MAIL_SMTP_PORT',     587);                         // 587 (TLS) | 465 (SSL)
define('MAIL_SMTP_SECURE',   'tls');                       // 'tls' ou 'ssl'
define('MAIL_SMTP_USER',     'votre.email@gmail.com');     // ← votre adresse email SMTP
define('MAIL_SMTP_PASS',     'xxxx xxxx xxxx xxxx');       // ← mot de passe d'application Gmail
define('MAIL_FROM_EMAIL',    'votre.email@gmail.com');
define('MAIL_FROM_NAME',     'TontineApp Cameroun');

define('APP_NAME',           'TontineApp');
define('APP_URL',            'http://localhost/tontine');  // ← URL de votre app (sans slash final)
define('APP_SUPPORT_EMAIL',  'votre.email@gmail.com');

// ──────────────────────────────────────────────────────────────────────────
//  Chargement de PHPMailer
// ──────────────────────────────────────────────────────────────────────────
function _loadMailer(): bool
{
    // Composer autoload (prioritaire)
    if (file_exists(__DIR__ . '/vendor/autoload.php')) {
        require_once __DIR__ . '/vendor/autoload.php';
        return true;
    }
    // Inclusion manuelle
    $manual = __DIR__ . '/phpmailer/src/';
    if (file_exists($manual . 'PHPMailer.php')) {
        require_once $manual . 'Exception.php';
        require_once $manual . 'PHPMailer.php';
        require_once $manual . 'SMTP.php';
        return true;
    }
    return false;
}

// ──────────────────────────────────────────────────────────────────────────
//  Fonction principale d'envoi
// ──────────────────────────────────────────────────────────────────────────
/**
 * @param string $toEmail   Adresse du destinataire
 * @param string $toName    Nom du destinataire
 * @param string $subject   Objet de l'email
 * @param string $htmlBody  Corps HTML
 * @return bool|string      true si succès, message d'erreur sinon
 */
function sendMail(string $toEmail, string $toName, string $subject, string $htmlBody): bool|string
{
    if (!_loadMailer()) {
        // Fallback : mail() natif PHP (moins fiable, sans SMTP)
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/html; charset=UTF-8\r\n";
        $headers .= "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM_EMAIL . ">\r\n";
        return mail($toEmail, $subject, $htmlBody, $headers)
            ? true
            : 'Erreur mail() natif PHP';
    }

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = MAIL_SMTP_HOST;
        $mail->Port       = MAIL_SMTP_PORT;
        $mail->SMTPSecure = MAIL_SMTP_SECURE === 'ssl'
            ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_SMTP_USER;
        $mail->Password   = MAIL_SMTP_PASS;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody));

        $mail->send();
        return true;
    } catch (\Exception $e) {
        return $e->getMessage();
    }
}

// ──────────────────────────────────────────────────────────────────────────
//  Enveloppe HTML commune à tous les emails
// ──────────────────────────────────────────────────────────────────────────
/**
 * ✅ CORRIGÉ : heredoc fermé correctement, balises footer complètes
 */
function _emailWrapper(string $content, string $preheader = ''): string
{
    $appName      = APP_NAME;
    $supportEmail = APP_SUPPORT_EMAIL;
    $year         = date('Y');

    return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>{$preheader}</title>
</head>
<body style="margin:0;padding:0;background:#f0f4fa;font-family:'Segoe UI',Arial,sans-serif">
<table width="100%" cellpadding="0" cellspacing="0" border="0"
       style="background:#f0f4fa;padding:32px 16px">
  <tr><td align="center">
    <table width="580" cellpadding="0" cellspacing="0" border="0"
           style="max-width:580px;width:100%">

      <!-- ── En-tête ── -->
      <tr><td style="background:linear-gradient(135deg,#060a12 0%,#0c1a2e 100%);
                     border-radius:16px 16px 0 0;padding:32px 40px;text-align:center">
        <div style="display:inline-block;background:linear-gradient(135deg,#f0b429,#f97316);
                    border-radius:12px;width:48px;height:48px;line-height:48px;
                    font-size:22px;text-align:center">🪙</div>
        <h1 style="margin:12px 0 0;color:#fff;font-size:22px;font-weight:700;
                   letter-spacing:-0.03em">{$appName}</h1>
        <p style="margin:4px 0 0;color:#f0b429;font-size:11px;font-weight:700;
                  letter-spacing:.15em;text-transform:uppercase">Cameroun</p>
      </td></tr>

      <!-- ── Corps ── -->
      <tr><td style="background:#ffffff;padding:40px;
                     border-left:1px solid #e4e9f2;border-right:1px solid #e4e9f2">
        {$content}
      </td></tr>

      <!-- ── Pied de page ── -->
      <tr><td style="background:#f7f9fc;border:1px solid #e4e9f2;border-top:none;
                     border-radius:0 0 16px 16px;padding:20px 40px;text-align:center">
        <p style="margin:0 0 8px;color:#94a3b8;font-size:12px;line-height:1.6">
          Cet email a été envoyé par <strong>{$appName}</strong>.<br>
          Si vous n'êtes pas à l'origine de cette action, ignorez ce message ou
          <a href="mailto:{$supportEmail}"
             style="color:#3b82f6;text-decoration:none">contactez notre support</a>.
        </p>
        <p style="margin:0;color:#cbd5e1;font-size:11px">
          &copy; {$year} {$appName} &mdash; Tous droits réservés
        </p>
      </td></tr>

    </table>
  </td></tr>
</table>
</body>
</html>
HTML;
}

// ──────────────────────────────────────────────────────────────────────────
//  1. Alerte de connexion
// ──────────────────────────────────────────────────────────────────────────
/**
 * ✅ CORRIGÉ : heredoc fermé correctement, bouton "Changer mon mot de passe" restauré
 */
function sendLoginAlert(array $user): bool|string
{
    $prenom    = htmlspecialchars($user['prenom']);
    $nom       = htmlspecialchars($user['nom']);
    $email     = htmlspecialchars($user['email']);
    $role      = $user['role'] === 'admin' ? 'Administrateur' : 'Membre';
    $time      = date('d/m/Y à H:i:s');
    $ip        = htmlspecialchars($_SERVER['REMOTE_ADDR'] ?? 'N/A');
    $agent     = htmlspecialchars(substr($_SERVER['HTTP_USER_AGENT'] ?? 'Inconnu', 0, 120));
    $roleColor = $user['role'] === 'admin' ? '#a78bfa' : '#3b82f6';
    $resetLink = APP_URL . '/forgot_password.php';

    $content = <<<HTML
    <p style="margin:0 0 6px;color:#64748b;font-size:13px;font-weight:600;
              letter-spacing:.08em;text-transform:uppercase">Alerte de sécurité</p>
    <h2 style="margin:0 0 24px;color:#060a12;font-size:24px;font-weight:700;
               letter-spacing:-0.04em">Nouvelle connexion détectée</h2>

    <p style="margin:0 0 20px;color:#475569;font-size:15px;line-height:1.6">
      Bonjour <strong>{$prenom} {$nom}</strong>,<br>
      Une connexion à votre compte <strong>TontineApp</strong> vient d'être effectuée.
    </p>

    <!-- Détails de la connexion -->
    <table cellpadding="0" cellspacing="0" border="0" width="100%"
           style="background:#f8fafc;border:1px solid #e4e9f2;border-radius:12px;
                  overflow:hidden;margin-bottom:28px">
      <tr><td style="padding:20px 24px">
        <table cellpadding="0" cellspacing="0" border="0" width="100%">
          <tr>
            <td style="padding:8px 0;border-bottom:1px solid #e4e9f2">
              <span style="color:#94a3b8;font-size:12px;font-weight:600;
                           text-transform:uppercase;letter-spacing:.08em">Compte</span><br>
              <span style="color:#0f172a;font-size:14px;font-weight:600;
                           margin-top:2px;display:inline-block">{$email}</span>
            </td>
          </tr>
          <tr>
            <td style="padding:8px 0;border-bottom:1px solid #e4e9f2">
              <span style="color:#94a3b8;font-size:12px;font-weight:600;
                           text-transform:uppercase;letter-spacing:.08em">Rôle</span><br>
              <span style="display:inline-block;margin-top:4px;
                           background:rgba(167,139,250,.12);color:{$roleColor};
                           border-radius:50px;padding:3px 12px;
                           font-size:12px;font-weight:700">{$role}</span>
            </td>
          </tr>
          <tr>
            <td style="padding:8px 0;border-bottom:1px solid #e4e9f2">
              <span style="color:#94a3b8;font-size:12px;font-weight:600;
                           text-transform:uppercase;letter-spacing:.08em">Date &amp; heure</span><br>
              <span style="color:#0f172a;font-size:14px;font-weight:600;
                           margin-top:2px;display:inline-block">📅 {$time}</span>
            </td>
          </tr>
          <tr>
            <td style="padding:8px 0;border-bottom:1px solid #e4e9f2">
              <span style="color:#94a3b8;font-size:12px;font-weight:600;
                           text-transform:uppercase;letter-spacing:.08em">Adresse IP</span><br>
              <span style="color:#0f172a;font-size:14px;font-weight:600;
                           margin-top:2px;display:inline-block;
                           font-family:monospace">🌐 {$ip}</span>
            </td>
          </tr>
          <tr>
            <td style="padding:8px 0">
              <span style="color:#94a3b8;font-size:12px;font-weight:600;
                           text-transform:uppercase;letter-spacing:.08em">Navigateur</span><br>
              <span style="color:#64748b;font-size:12px;margin-top:2px;
                           display:inline-block">🖥 {$agent}</span>
            </td>
          </tr>
        </table>
      </td></tr>
    </table>

    <!-- Alerte -->
    <div style="background:#fff8e1;border:1px solid #fde68a;border-left:4px solid #f0b429;
                border-radius:8px;padding:16px 20px;margin-bottom:24px">
      <p style="margin:0;color:#92600a;font-size:13px;line-height:1.6">
        ⚠️ <strong>Ce n'était pas vous ?</strong>
        Changez immédiatement votre mot de passe en cliquant sur le bouton ci-dessous.
      </p>
    </div>

    <!-- Bouton sécurité -->
    <table cellpadding="0" cellspacing="0" border="0" width="100%">
      <tr><td align="center">
        <a href="{$resetLink}"
           style="display:inline-block;background:linear-gradient(135deg,#ef4444,#b91c1c);
                  color:#fff;text-decoration:none;padding:14px 36px;border-radius:10px;
                  font-size:15px;font-weight:700;letter-spacing:.02em;
                  box-shadow:0 4px 20px rgba(239,68,68,.30)">
          🔒 Sécuriser mon compte
        </a>
      </td></tr>
    </table>
HTML;

    return sendMail(
        $user['email'],
        "{$user['prenom']} {$user['nom']}",
        "🔐 Nouvelle connexion à votre compte TontineApp",
        _emailWrapper($content, 'Alerte de connexion — TontineApp')
    );
}

// ──────────────────────────────────────────────────────────────────────────
//  2. Email de réinitialisation de mot de passe
// ──────────────────────────────────────────────────────────────────────────
function sendPasswordResetEmail(array $user, string $token): bool|string
{
    $prenom  = htmlspecialchars($user['prenom']);
    $nom     = htmlspecialchars($user['nom']);
    $link    = APP_URL . '/reset_confirm.php?token=' . urlencode($token) . '&type=reset';
    $expires = date('d/m/Y à H:i', strtotime('+1 hour'));

    $content = <<<HTML
    <p style="margin:0 0 6px;color:#64748b;font-size:13px;font-weight:600;
              letter-spacing:.08em;text-transform:uppercase">Sécurité du compte</p>
    <h2 style="margin:0 0 24px;color:#060a12;font-size:24px;font-weight:700;
               letter-spacing:-0.04em">Réinitialisation de<br>votre mot de passe</h2>

    <p style="margin:0 0 24px;color:#475569;font-size:15px;line-height:1.6">
      Bonjour <strong>{$prenom} {$nom}</strong>,<br>
      Vous avez demandé une réinitialisation de votre mot de passe.
      Cliquez sur le bouton ci-dessous pour en définir un nouveau.
    </p>

    <!-- Bouton principal -->
    <table cellpadding="0" cellspacing="0" border="0" width="100%"
           style="margin-bottom:24px">
      <tr><td align="center">
        <a href="{$link}"
           style="display:inline-block;background:linear-gradient(135deg,#060a12,#1a2540);
                  color:#fff;text-decoration:none;padding:14px 36px;border-radius:10px;
                  font-size:15px;font-weight:700;letter-spacing:.02em;
                  box-shadow:0 4px 20px rgba(6,10,18,.25)">
          🔑 Réinitialiser mon mot de passe
        </a>
      </td></tr>
    </table>

    <!-- Lien texte de secours -->
    <div style="background:#f8fafc;border:1px solid #e4e9f2;border-radius:10px;
                padding:16px 20px;margin-bottom:24px">
      <p style="margin:0;color:#64748b;font-size:12px;line-height:1.7">
        🔗 Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>
        <a href="{$link}" style="color:#3b82f6;word-break:break-all;font-size:11px">{$link}</a>
      </p>
    </div>

    <!-- Avertissement expiration -->
    <div style="background:#fff5f5;border:1px solid #fecaca;border-left:4px solid #ef4444;
                border-radius:8px;padding:16px 20px">
      <p style="margin:0;color:#7f1d1d;font-size:13px;line-height:1.6">
        ⏰ Ce lien expire le <strong>{$expires}</strong> (validité : 1 heure).<br>
        Si vous n'avez pas fait cette demande, ignorez cet email —
        votre mot de passe restera inchangé.
      </p>
    </div>
HTML;

    return sendMail(
        $user['email'],
        "{$user['prenom']} {$user['nom']}",
        "🔑 Réinitialisation de votre mot de passe — TontineApp",
        _emailWrapper($content, 'Réinitialisation de mot de passe')
    );
}

// ──────────────────────────────────────────────────────────────────────────
//  3. Email lien magique (connexion sans mot de passe)
// ──────────────────────────────────────────────────────────────────────────
function sendMagicLinkEmail(array $user, string $token): bool|string
{
    $prenom  = htmlspecialchars($user['prenom']);
    $nom     = htmlspecialchars($user['nom']);
    $link    = APP_URL . '/reset_confirm.php?token=' . urlencode($token) . '&type=magic';
    $expires = date('H:i', strtotime('+15 minutes'));

    $content = <<<HTML
    <p style="margin:0 0 6px;color:#64748b;font-size:13px;font-weight:600;
              letter-spacing:.08em;text-transform:uppercase">Connexion sécurisée</p>
    <h2 style="margin:0 0 24px;color:#060a12;font-size:24px;font-weight:700;
               letter-spacing:-0.04em">Votre lien de<br>connexion magique ✨</h2>

    <p style="margin:0 0 24px;color:#475569;font-size:15px;line-height:1.6">
      Bonjour <strong>{$prenom} {$nom}</strong>,<br>
      Cliquez sur le bouton ci-dessous pour vous connecter instantanément —
      aucun mot de passe requis.
    </p>

    <!-- Bouton principal -->
    <table cellpadding="0" cellspacing="0" border="0" width="100%"
           style="margin-bottom:24px">
      <tr><td align="center">
        <a href="{$link}"
           style="display:inline-block;background:linear-gradient(135deg,#3b82f6,#6366f1);
                  color:#fff;text-decoration:none;padding:14px 36px;border-radius:10px;
                  font-size:15px;font-weight:700;letter-spacing:.02em;
                  box-shadow:0 4px 20px rgba(59,130,246,.35)">
          ✨ Me connecter maintenant
        </a>
      </td></tr>
    </table>

    <!-- Lien texte de secours -->
    <div style="background:#f8fafc;border:1px solid #e4e9f2;border-radius:10px;
                padding:16px 20px;margin-bottom:24px">
      <p style="margin:0;color:#64748b;font-size:12px;line-height:1.7">
        🔗 Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>
        <a href="{$link}" style="color:#3b82f6;word-break:break-all;font-size:11px">{$link}</a>
      </p>
    </div>

    <!-- Avertissement expiration -->
    <div style="background:#eff6ff;border:1px solid #bfdbfe;border-left:4px solid #3b82f6;
                border-radius:8px;padding:16px 20px">
      <p style="margin:0;color:#1e3a5f;font-size:13px;line-height:1.6">
        ⏰ Ce lien est valide jusqu'à <strong>{$expires}</strong> (15 minutes).<br>
        Il ne peut être utilisé <strong>qu'une seule fois</strong>.<br>
        Si vous n'avez pas demandé ce lien, ignorez cet email — votre compte est en sécurité.
      </p>
    </div>
HTML;

    return sendMail(
        $user['email'],
        "{$user['prenom']} {$user['nom']}",
        "✨ Votre lien de connexion TontineApp",
        _emailWrapper($content, 'Connexion magique — TontineApp')
    );
}

// ──────────────────────────────────────────────────────────────────────────
//  4. Email de bienvenue (nouveau membre)
// ──────────────────────────────────────────────────────────────────────────
function sendWelcomeEmail(array $user): bool|string
{
    $prenom   = htmlspecialchars($user['prenom']);
    $nom      = htmlspecialchars($user['nom']);
    $email    = htmlspecialchars($user['email']);
    $loginUrl = APP_URL . '/login.php';

    $content = <<<HTML
    <p style="margin:0 0 6px;color:#64748b;font-size:13px;font-weight:600;
              letter-spacing:.08em;text-transform:uppercase">Bienvenue</p>
    <h2 style="margin:0 0 24px;color:#060a12;font-size:24px;font-weight:700;
               letter-spacing:-0.04em">Votre compte est prêt 🎉</h2>

    <p style="margin:0 0 24px;color:#475569;font-size:15px;line-height:1.6">
      Bonjour <strong>{$prenom} {$nom}</strong>,<br>
      Bienvenue sur <strong>TontineApp Cameroun</strong> ! Votre compte a été créé avec succès.
      Vous pouvez dès maintenant vous connecter et rejoindre vos tontines.
    </p>

    <!-- Infos compte -->
    <table cellpadding="0" cellspacing="0" border="0" width="100%"
           style="background:#f8fafc;border:1px solid #e4e9f2;border-radius:12px;
                  overflow:hidden;margin-bottom:28px">
      <tr><td style="padding:20px 24px">
        <table cellpadding="0" cellspacing="0" border="0" width="100%">
          <tr>
            <td style="padding:8px 0">
              <span style="color:#94a3b8;font-size:12px;font-weight:600;
                           text-transform:uppercase;letter-spacing:.08em">Adresse email</span><br>
              <span style="color:#0f172a;font-size:14px;font-weight:600;
                           margin-top:2px;display:inline-block">✉️ {$email}</span>
            </td>
          </tr>
        </table>
      </td></tr>
    </table>

    <!-- Bouton connexion -->
    <table cellpadding="0" cellspacing="0" border="0" width="100%"
           style="margin-bottom:24px">
      <tr><td align="center">
        <a href="{$loginUrl}"
           style="display:inline-block;background:linear-gradient(135deg,#f0b429,#f97316);
                  color:#fff;text-decoration:none;padding:14px 36px;border-radius:10px;
                  font-size:15px;font-weight:700;letter-spacing:.02em;
                  box-shadow:0 4px 20px rgba(240,180,41,.35)">
          🚀 Accéder à mon espace
        </a>
      </td></tr>
    </table>

    <!-- Conseil sécurité -->
    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-left:4px solid #22c55e;
                border-radius:8px;padding:16px 20px">
      <p style="margin:0;color:#14532d;font-size:13px;line-height:1.6">
        🛡️ <strong>Conseil sécurité :</strong> utilisez un mot de passe fort et unique.<br>
        N'hésitez pas à activer la connexion par lien magique pour plus de confort.
      </p>
    </div>
HTML;

    return sendMail(
        $user['email'],
        "{$user['prenom']} {$user['nom']}",
        "🎉 Bienvenue sur TontineApp — Votre compte est prêt",
        _emailWrapper($content, 'Bienvenue sur TontineApp')
    );
}

// ──────────────────────────────────────────────────────────────────────────
//  5. Notification de cotisation reçue
// ──────────────────────────────────────────────────────────────────────────
function sendContributionNotification(array $user, array $cotisation): bool|string
{
    $prenom    = htmlspecialchars($user['prenom']);
    $nom       = htmlspecialchars($user['nom']);
    $montant   = number_format((float)$cotisation['montant'], 0, ',', ' ');
    $tontine   = htmlspecialchars($cotisation['tontine_nom'] ?? 'Votre tontine');
    $date      = date('d/m/Y', strtotime($cotisation['date'] ?? 'now'));
    $solde     = number_format((float)($cotisation['solde'] ?? 0), 0, ',', ' ');
    $dashUrl   = APP_URL . '/dashboard.php';

    $content = <<<HTML
    <p style="margin:0 0 6px;color:#64748b;font-size:13px;font-weight:600;
              letter-spacing:.08em;text-transform:uppercase">Cotisation</p>
    <h2 style="margin:0 0 24px;color:#060a12;font-size:24px;font-weight:700;
               letter-spacing:-0.04em">Paiement enregistré ✅</h2>

    <p style="margin:0 0 20px;color:#475569;font-size:15px;line-height:1.6">
      Bonjour <strong>{$prenom} {$nom}</strong>,<br>
      Votre cotisation pour <strong>{$tontine}</strong> a bien été enregistrée.
    </p>

    <!-- Détails du paiement -->
    <table cellpadding="0" cellspacing="0" border="0" width="100%"
           style="background:#f8fafc;border:1px solid #e4e9f2;border-radius:12px;
                  overflow:hidden;margin-bottom:28px">
      <tr><td style="padding:20px 24px">
        <table cellpadding="0" cellspacing="0" border="0" width="100%">
          <tr>
            <td style="padding:8px 0;border-bottom:1px solid #e4e9f2">
              <span style="color:#94a3b8;font-size:12px;font-weight:600;
                           text-transform:uppercase;letter-spacing:.08em">Tontine</span><br>
              <span style="color:#0f172a;font-size:14px;font-weight:600;
                           margin-top:2px;display:inline-block">🪙 {$tontine}</span>
            </td>
          </tr>
          <tr>
            <td style="padding:8px 0;border-bottom:1px solid #e4e9f2">
              <span style="color:#94a3b8;font-size:12px;font-weight:600;
                           text-transform:uppercase;letter-spacing:.08em">Montant versé</span><br>
              <span style="color:#16a34a;font-size:20px;font-weight:800;
                           margin-top:2px;display:inline-block">+{$montant} FCFA</span>
            </td>
          </tr>
          <tr>
            <td style="padding:8px 0;border-bottom:1px solid #e4e9f2">
              <span style="color:#94a3b8;font-size:12px;font-weight:600;
                           text-transform:uppercase;letter-spacing:.08em">Date</span><br>
              <span style="color:#0f172a;font-size:14px;font-weight:600;
                           margin-top:2px;display:inline-block">📅 {$date}</span>
            </td>
          </tr>
          <tr>
            <td style="padding:8px 0">
              <span style="color:#94a3b8;font-size:12px;font-weight:600;
                           text-transform:uppercase;letter-spacing:.08em">Solde cumulé</span><br>
              <span style="color:#0f172a;font-size:14px;font-weight:600;
                           margin-top:2px;display:inline-block">💰 {$solde} FCFA</span>
            </td>
          </tr>
        </table>
      </td></tr>
    </table>

    <!-- Bouton tableau de bord -->
    <table cellpadding="0" cellspacing="0" border="0" width="100%">
      <tr><td align="center">
        <a href="{$dashUrl}"
           style="display:inline-block;background:linear-gradient(135deg,#16a34a,#15803d);
                  color:#fff;text-decoration:none;padding:14px 36px;border-radius:10px;
                  font-size:15px;font-weight:700;letter-spacing:.02em;
                  box-shadow:0 4px 20px rgba(22,163,74,.30)">
          📊 Voir mon tableau de bord
        </a>
      </td></tr>
    </table>
HTML;

    return sendMail(
        $user['email'],
        "{$user['prenom']} {$user['nom']}",
        "✅ Cotisation enregistrée — {$tontine}",
        _emailWrapper($content, 'Cotisation reçue — TontineApp')
    );
}