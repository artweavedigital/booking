<?php
/**
 * Vue de configuration — Module Agenda ZwiiCMS
 * Accessible uniquement aux administrateurs (ROLE_ADMIN).
 *
 * Données dans booking::$current :
 *   bookings — toutes les réservations (avec id injecté), triées par date décroissante
 *
 * Données dans booking::$config :
 *   resources      — tableau des ressources
 *   advanceDays    — délai minimum de réservation
 *   emailAdmin     — email de notification
 *   defaultResource— ressource affichée par défaut
 */

$config   = booking::$config;
$resources = $config['resources'] ?? [];
$bookings  = booking::$current['bookings'] ?? [];
$baseUrl   = helper::baseUrl();
$pageId    = $this->getUrl(0);

// Constantes de mode pour les selects
$modeOptions = [
    booking::MODE_SLOT  => 'Créneau horaire (restaurant, rendez-vous)',
    booking::MODE_NIGHT => 'Nuitée (gîte, chambre d\'hôte)',
    booking::MODE_FLEX  => 'Flexible (vélo, salle de réunion)',
];


// Mode d’affichage frontend
$frontendOptions = [
    'agenda'     => 'Agenda (Jour → Semaine → Mois)',
    'hebergement'=> 'Hébergement (Mois uniquement)',
];

// Libellés de statut
$statusLabels = [
    booking::STATUS_PENDING   => '⏳ En attente',
    booking::STATUS_CONFIRMED => '✔ Confirmée',
    booking::STATUS_CANCELLED => '✘ Annulée',
];

// IDs de ressources pour le sélecteur "ressource par défaut"
$resOptions = [];
foreach ($resources as $rid => $rv) {
    $resOptions[$rid] = $rv['label'] ?? $rid;
}
?>

<?php /* ════════════════════════════════════════════════════════
   SECTION 1 — PARAMÈTRES GÉNÉRAUX
════════════════════════════════════════════════════════ */ ?>
<div class="agendaConfigSection">
    <h3 class="agendaConfigH3">Paramètres généraux</h3>
    <?php echo template::formOpen('agendaConfigForm'); ?>

        <div class="row">
            <div class="col12">
                <?php echo template::submit('cfgSubmitTop', [
                    'value' => 'Enregistrer la configuration',
                    'ico'   => 'check',
                    'class' => 'buttonBlue',
                ]); ?>
            </div>
        </div>


        <div class="row">
            <div class="col4">
                <?php echo template::mail('cfgEmailAdmin', [
                    'label'  => 'Email de notification admin',
                    'value'  => $config['emailAdmin'] ?? '',
                    'help'   => 'Reçoit un email à chaque nouvelle demande publique',
                    'before' => false,
                ]); ?>
            </div>
            <div class="col4">
                <?php echo template::number('cfgAdvanceDays', [
                    'label'  => 'Délai minimum de réservation (jours)',
                    'value'  => $config['advanceDays'] ?? 0,
                    'min'    => 0,
                    'help'   => '0 = pas de délai minimum',
                    'before' => false,
                ]); ?>
            </div>
            <div class="col4">
                <?php echo template::select('cfgDefaultResource', $resOptions ?: ['' => '—'], [
                    'label'    => 'Ressource affichée par défaut',
                    'selected' => $config['defaultResource'] ?? '',
                    'before'   => false,
                ]); ?>
            </div>
        <div class="row">
            <div class="col6">
                <?php echo template::select('cfgFrontendMode', $frontendOptions, [
                    'label'    => 'Front-end',
                    'selected' => $config['frontendMode'] ?? 'agenda',
                    'help'     => 'Hébergement : mois uniquement (arrivée/départ). Agenda : Jour → Semaine → Mois (resto, rendez-vous, locations).',
                    'before'   => false,
                ]); ?>
            </div>
        </div>

        </div>


        <div class="row">
            <div class="col6">
                <?php echo template::checkbox('cfgShowPageContent', true, 'Afficher le contenu de page', [
                    'checked' => !empty($config['showPageContent']),
                    'help'    => 'Désactive-le pour éviter l’affichage « Contenu de votre nouvelle page. » sous le module.',
                    'before'  => false,
                ]); ?>
            </div>
            <div class="col6">
                <?php echo template::checkbox('cfgShowMonthQuickAdd', true, 'Afficher « Nouvelle réservation » sous le mois (admin)', [
                    'checked' => !empty($config['showMonthQuickAdd']),
                    'help'    => 'Formulaire d’ajout rapide (utile si tu bloques souvent des dates depuis la vue Mois).',
                    'before'  => false,
                ]); ?>
            </div>
        </div>

        <?php /* ── Ressources ───────────────────────────────────────── */ ?>
        <h3 class="agendaConfigH3">Ressources</h3>

        <?php if (empty($resources)): ?>
            <p class="agendaEmpty">Aucune ressource configurée.</p>
        <?php else: ?>
            <?php foreach ($resources as $rid => $rv): ?>
                <div class="block agendaResBlock">
                    <h4><?= htmlspecialchars(html_entity_decode(html_entity_decode((string)($rv['label'] ?? $rid), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?>
                        <small class="agendaResId">(<?= htmlspecialchars($rid) ?>)</small>
                    </h4>
                    <div class="row">
                        <div class="col4">
                            <?php echo template::text('res[' . $rid . '][label]', [
                                'label'  => 'Nom',
                                'value'  => $rv['label'] ?? '',
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col4">
                            <?php echo template::select('res[' . $rid . '][mode]', $modeOptions, [
                                'label'    => 'Mode de calcul',
                                'selected' => $rv['mode'] ?? booking::MODE_SLOT,
                                'before'   => false,
                            ]); ?>
                        </div>
                        <div class="col4">
                            <?php echo template::text('res[' . $rid . '][linked]', [
                                'label'       => 'ID ressource liée (optionnel)',
                                'value'       => $rv['linked'] ?? '',
                                'placeholder' => 'ex : r2a3b1',
                                'help'        => 'ID d\'une autre ressource proposée en option',
                                'before'      => false,
                            ]); ?>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col2">
                            <?php echo template::number('res[' . $rid . '][units]', [
                                'label'  => 'Nombre d\'unités',
                                'value'  => $rv['units'] ?? 1,
                                'min'    => 1,
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col2">
                            <?php echo template::text('res[' . $rid . '][unitPrefix]', [
                                'label'  => 'Préfixe unité',
                                'value'  => $rv['unitPrefix'] ?? 'Unité',
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col2">
                            <?php echo template::text('res[' . $rid . '][guestLabel]', [
                                'label'  => 'Libellé invités',
                                'value'  => $rv['guestLabel'] ?? 'Personnes',
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col2">
                            <?php echo template::number('res[' . $rid . '][duration]', [
                                'label'  => 'Durée créneau (min)',
                                'value'  => $rv['duration'] ?? 60,
                                'min'    => 5,
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col2">
                            <div class="inputWrapper">
                                <label>Activée</label>
                                <?php echo template::checkbox(
                                    'res[' . $rid . '][enabled]',
                                    '1',
                                    'Activée',
                                    ['checked' => !empty($rv['enabled']), 'before' => false]
                                ); ?>
                            </div>
                        </div>
                        <div class="col2">
                            <div class="inputWrapper">
                                <label>Publique</label>
                                <?php echo template::checkbox(
                                    'res[' . $rid . '][public]',
                                    '1',
                                    'Visible sur le site',
                                    ['checked' => !empty($rv['public']), 'before' => false]
                                ); ?>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col2">
                            <?php echo template::date('res[' . $rid . '][dayStart]', [
                                'label'  => 'Ouverture',
                                'type'   => 'time',
                                'value'  => strtotime('today ' . ($rv['dayStart'] ?? '08:00')),
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col2">
                            <?php echo template::date('res[' . $rid . '][dayEnd]', [
                                'label'  => 'Fermeture',
                                'type'   => 'time',
                                'value'  => strtotime('today ' . ($rv['dayEnd'] ?? '20:00')),
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col2">
                            <?php echo template::date('res[' . $rid . '][amStart]', [
                                'label'  => 'Matin début',
                                'type'   => 'time',
                                'value'  => strtotime('today ' . ($rv['amStart'] ?? '08:00')),
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col2">
                            <?php echo template::date('res[' . $rid . '][amEnd]', [
                                'label'  => 'Matin fin',
                                'type'   => 'time',
                                'value'  => strtotime('today ' . ($rv['amEnd'] ?? '12:00')),
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col2">
                            <?php echo template::date('res[' . $rid . '][pmStart]', [
                                'label'  => 'Après-midi début',
                                'type'   => 'time',
                                'value'  => strtotime('today ' . ($rv['pmStart'] ?? '13:00')),
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col2">
                            <?php echo template::date('res[' . $rid . '][pmEnd]', [
                                'label'  => 'Après-midi fin',
                                'type'   => 'time',
                                'value'  => strtotime('today ' . ($rv['pmEnd'] ?? '18:00')),
                                'before' => false,
                            ]); ?>
                        </div>
                    </div>
                    <?php /* Bouton suppression de la ressource */ ?>
                    <div class="row">
                        <div class="col12">
                            <button type="submit" name="deleteRes" value="<?= htmlspecialchars($rid) ?>"
                                    class="agendaBtnDelRes buttonRed"
                                    onclick="return confirm('Supprimer la ressource « <?= htmlspecialchars(html_entity_decode(html_entity_decode((string)($rv['label'] ?? $rid), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?> » ? Les réservations liées ne seront PAS supprimées.')">
                                Supprimer cette ressource
                            </button>
                        </div>
                    </div>
                </div><?php /* fin .agendaResBlock */ ?>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php /* ── Ajouter une nouvelle ressource ──────────────────── */ ?>
        <div class="block">
            <h4>Ajouter une ressource</h4>
            <div class="row">
                <div class="col6">
                    <?php echo template::text('newResLabel', [
                        'label'       => 'Nom de la nouvelle ressource',
                        'placeholder' => 'ex : Vélo électrique',
                        'before'      => false,
                    ]); ?>
                </div>
                <div class="col6">
                    <?php echo template::select('newResMode', $modeOptions, [
                        'label'  => 'Mode',
                        'before' => false,
                    ]); ?>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col12">
                <?php echo template::submit('cfgSubmit', ['value' => 'Enregistrer la configuration']); ?>
            </div>
        </div>

    <?php echo template::formClose(); ?>
</div>

<?php /* ════════════════════════════════════════════════════════
   SECTION 2 — LISTE DES RÉSERVATIONS
════════════════════════════════════════════════════════ */ ?>
<div class="agendaConfigSection">
    <h3 class="agendaConfigH3">Toutes les réservations
        <small>(<?= count($bookings) ?>)</small>
    </h3>

    <?php if (empty($bookings)): ?>
        <p class="agendaEmpty">Aucune réservation enregistrée.</p>
    <?php else: ?>
        <div class="tableWrapper">
            <table class="table agendaBookingTable">
                <thead>
                    <tr>
                        <th class="col2">Date</th>
                        <th class="col2">Client</th>
                        <th class="col1">Ressource</th>
                        <th class="col1">Unité</th>
                        <th class="col1">Statut</th>
                        <th class="col2">Source</th>
                        <th class="col3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $b): ?>
                        <?php
                        $bid       = $b['id']         ?? '';
                        $resLabel  = $resources[$b['resourceId'] ?? '']['label'] ?? ($b['resourceId'] ?? '?');
                        $resLabel  = html_entity_decode(html_entity_decode((string)$resLabel, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $status    = $b['status']     ?? booking::STATUS_PENDING;
                        $startStr  = !empty($b['start']) ? date('d/m/Y H:i', (int)$b['start']) : '—';
                        $endStr    = !empty($b['end'])   ? date('d/m/Y H:i', (int)$b['end'])   : '—';
                        $rMode     = $resources[$b['resourceId'] ?? '']['mode'] ?? '';
                        $nInfo     = '';
                        if ($rMode === booking::MODE_NIGHT && !empty($b['start']) && !empty($b['end'])) {
                            $n = (int)($b['nights'] ?? 0);
                            if ($n <= 0) {
                                try {
                                    $a = new DateTimeImmutable(date('Y-m-d', (int)$b['start']));
                                    $d = new DateTimeImmutable(date('Y-m-d', (int)$b['end']));
                                    $n = $d->diff($a)->days;
                                } catch (Exception $e) { $n = 0; }
                            }
                            if ($n > 0) {
                                $days = $n + 1;
                                $nInfo = $n . ' nuit' . ($n > 1 ? 's' : '') . ' — ' . $days . ' jour' . ($days > 1 ? 's' : '');
                            }
                        }
                        $isInvalid = (empty($b['resourceId']) || empty($b['start']) || empty($b['end']));
                        ?>
                        <tr>
                            <td><?= $startStr ?><br><span style="font-size:.8em;color:#94A5B0;">→ <?= $endStr ?></span><?php if ($nInfo): ?><br><span style="font-size:.8em;color:#50616C;">📅 <?= htmlspecialchars($nInfo) ?></span><?php endif; ?><?php if ($isInvalid): ?><br><span style="font-size:.8em;color:#E74C3C;">⚠ Entrée incomplète</span><?php endif; ?></td>
                            <td>
                                <?= htmlspecialchars($b['name'] ?? '—') ?>
                                <?php if (!empty($b['email'])): ?>
                                    <br><a href="mailto:<?= htmlspecialchars($b['email']) ?>" style="font-size:.8em;"><?= htmlspecialchars($b['email']) ?></a>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($resLabel) ?></td>
                            <td style="text-align:center;">
                                <?php
                                $uList = (isset($b['units']) && is_array($b['units'])) ? array_values(array_filter(array_map('intval', $b['units']))) : [];
                                $q = (int)($b['qty'] ?? 0);
                                if ($q <= 0) $q = max(1, count($uList));
                                if ($q > 1) {
                                    $title = !empty($uList) ? ' title="' . htmlspecialchars('Unités : ' . implode(',', $uList)) . '"' : '';
                                    echo '<span' . $title . '>×' . $q . '</span>';
                                } else {
                                    echo (int)($b['unit'] ?? 1);
                                }
                                ?>
                            </td>
                            <td>
                                <span class="agendaStatus agendaStatus-<?= htmlspecialchars($status) ?>">
                                    <?= htmlspecialchars($statusLabels[$status] ?? $status) ?>
                                </span>
                            </td>
                            <td style="font-size:.8em;color:#94A5B0;"><?= htmlspecialchars($b['source'] ?? '') ?></td>
                            <td>
                                <?php if ($status === booking::STATUS_PENDING): ?>
                                    <form method="post" action="<?= $baseUrl . $pageId ?>/confirm/<?= urlencode($bid) ?>" style="display:inline;">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <button type="submit" class="button agendaBtnAction buttonGreen">✔ Confirmer</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($status !== booking::STATUS_CANCELLED): ?>
                                    <form method="post" action="<?= $baseUrl . $pageId ?>/cancel/<?= urlencode($bid) ?>" style="display:inline;">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <button type="submit" class="button agendaBtnAction" style="background:#F39C12;color:#fff;">✘ Annuler</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="<?= $baseUrl . $pageId ?>/delete/<?= urlencode($bid) ?>" style="display:inline;" onsubmit="return confirm('Supprimer définitivement cette réservation ?')">
                                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                    <button type="submit" class="button agendaBtnAction buttonRed">🗑</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
