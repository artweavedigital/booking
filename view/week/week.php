<?php
/**
 * Vue semaine — Module Agenda ZwiiCMS
 *
 * Affiche 7 colonnes (lun → dim) avec la grille horaire de chaque jour.
 * Le contrôleur expose self::$current['days'] : tableau de 7 grilles.
 *
 * Données dans booking::$current :
 *   resId     — ID ressource
 *   monday    — date du lundi (YYYY-MM-DD)
 *   monday_ts — timestamp du lundi
 *   visible   — ressources accessibles
 *   res       — config ressource
 *   days      — tableau de 7 : chacun a date, ts, slots, cells, units
 */

$cur      = booking::$current;
$res      = $cur['res']       ?? [];
$resId    = $cur['resId']     ?? '';
$visible  = $cur['visible']   ?? [];
$days     = $cur['days']      ?? [];
$monday   = $cur['monday']    ?? date('Y-m-d');
$mondayTs = $cur['monday_ts'] ?? strtotime($monday);

$mode    = $res['mode']       ?? booking::MODE_SLOT;
$prefix  = $res['unitPrefix'] ?? 'Unité';
$units   = !empty($days[0]['units']) ? (int)$days[0]['units'] : 1;
$baseUrl = helper::baseUrl();
$pageId  = $this->getUrl(0);
$isEditor = $this->isConnected() && ($this->getUser('role') >= common::ROLE_EDITOR);

// Navigation semaine
$prevMonday = date('Y-m-d', $mondayTs - 7 * 86400);
$nextMonday = date('Y-m-d', $mondayTs + 7 * 86400);

// Libellé de la semaine : "17 – 23 mars 2025"
$sundayTs  = $mondayTs + 6 * 86400;
$weekLabel = helper::dateUTF8('%d', $mondayTs, 'fr_FR') . ' – ' .
             helper::dateUTF8('%d %B %Y', $sundayTs, 'fr_FR');

// Noms des jours abrégés
$dayNames = ['Lun','Mar','Mer','Jeu','Ven','Sam','Dim'];
?>

<?php /* ── Barre de navigation ─────────────────────────────────────────── */ ?>
<div class="agendaNavBar row">
    <div class="col4">
        <?php if (count($visible) > 1): ?>
            <form method="get" style="margin:0;display:inline;">
                <input type="hidden" name="date" value="<?= $monday ?>">
                <select name="r" onchange="this.form.submit()">
                    <?php foreach ($visible as $rid => $rv): ?>
                        <option value="<?= htmlspecialchars($rid) ?>" <?= ($rid === $resId ? 'selected' : '') ?>>
                            <?= htmlspecialchars($rv['label'] ?? $rid) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php else: ?>
            <span class="agendaResTitle"><?= htmlspecialchars(html_entity_decode(html_entity_decode((string)($res['label'] ?? 'Agenda'), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?></span>
        <?php endif; ?>
    </div>

    <div class="col4 agendaDateNav">
        <a href="<?= $baseUrl . $pageId ?>/week?date=<?= $prevMonday ?>&amp;r=<?= urlencode($resId) ?>" class="button agendaBtnNav">&#8249;</a>
        <span class="agendaCurrentDate"><?= $weekLabel ?></span>
        <a href="<?= $baseUrl . $pageId ?>/week?date=<?= $nextMonday ?>&amp;r=<?= urlencode($resId) ?>" class="button agendaBtnNav">&#8250;</a>
    </div>

    <div class="col4 agendaViewLinks">
        <a href="<?= $baseUrl . $pageId ?>/week?date=<?= date('Y-m-d') ?>&amp;r=<?= urlencode($resId) ?>" class="button agendaBtnToday">Aujourd'hui</a>
        <a href="<?= $baseUrl . $pageId ?>/day?date=<?= $monday ?>&amp;r=<?= urlencode($resId) ?>" class="button agendaBtnView">Jour</a>
        <a href="<?= $baseUrl . $pageId ?>?view=month&amp;y=<?= date('Y', strtotime($monday)) ?>&amp;m=<?= date('n', strtotime($monday)) ?>&amp;r=<?= urlencode($resId) ?>" class="button agendaBtnView">Mois</a>
        <?php if (!$isEditor): ?>
            <a href="<?= $baseUrl . $pageId ?>/book?r=<?= urlencode($resId) ?>" class="button agendaBtnBook">Réserver</a>
        <?php endif; ?>
    </div>
</div>

<?php /* ── Grille semaine ─────────────────────────────────────────────── */ ?>
<?php
/*
 * On construit un tableau dont :
 *   - les colonnes sont les 7 jours
 *   - les lignes sont les créneaux horaires du premier jour non-vide
 *
 * Si les slots sont différents entre jours (improbable mais sûr), on prend
 * l'union des slots du premier jour.
 */
$refSlots = !empty($days[0]['slots']) ? $days[0]['slots'] : [];
// Clés de comparaison des lignes :
//  - night : date (YYYY-MM-DD)
//  - slot/flex : heure (HH:MM)
$refKeys = [];
if (($mode ?? booking::MODE_SLOT) === booking::MODE_NIGHT) {
    foreach ($refSlots as $ts) $refKeys[] = date('Y-m-d', $ts);
} else {
    foreach ($refSlots as $ts) $refKeys[] = date('H:i', $ts);
}

$today    = date('Y-m-d');
?>

<?php if (empty($refSlots)): ?>
    <p class="agendaEmpty">Aucun créneau configuré pour cette semaine.</p>
<?php else: ?>
<div class="tableWrapper agendaWeekWrapper">
    <table class="table agendaWeekGrid">
        <thead>
            <tr>
                <th class="agendaThTime">Heure</th>
                <?php foreach ($days as $di => $dayData): ?>
                    <?php
                    $isToday = ($dayData['date'] === $today);
                    $dayNum  = helper::dateUTF8('%d', $dayData['ts'], 'fr_FR');
                    ?>
                    <th class="agendaWeekTh <?= $isToday ? 'agendaWeekToday' : '' ?>">
                        <a href="<?= $baseUrl . $pageId ?>/day?date=<?= $dayData['date'] ?>&amp;r=<?= urlencode($resId) ?>"
                           class="agendaWeekDayLink">
                            <?= $dayNames[$di] ?><br>
                            <span class="agendaWeekDayNum"><?= $dayNum ?></span>
                        </a>
                    </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($refKeys as $si => $slotKey): ?>
                <tr class="agendaRow">
                    <td class="agendaTdTime">
                        <?php $dispTs = $refSlots[$si] ?? 0; ?>
                        <?= ($mode === booking::MODE_NIGHT)
                            ? htmlspecialchars(helper::dateUTF8('%d/%m', $dispTs, 'fr_FR'))
                            : date('H:i', $dispTs) ?>
                    </td>
                    <?php foreach ($days as $di => $dayData): ?>
                        <?php
                        // Récupérer la cellule correspondante pour ce jour
                        // (la cellule de l'unité 1 suffit pour une vue condensée ;
                        //  si plusieurs unités, on montre la plus "chargée")
                        $daySlots = $dayData['slots'] ?? [];
                        $dayCells = $dayData['cells'] ?? [];

                        // Chercher le slot le plus proche dans les données du jour
                        $cell = null;
                        foreach ($daySlots as $dsi => $dTs) {
                            if (((($mode ?? booking::MODE_SLOT) === booking::MODE_NIGHT) ? date('Y-m-d', $dTs) : date('H:i', $dTs)) === $slotKey) {
                                // Prendre la première unité non-libre (sinon la 1ère)
                                $bestCell = $dayCells[$dsi][1] ?? ['class' => 'slotFree', 'booking' => null, 'isStart' => false, 'label' => ''];
                                for ($u = 1; $u <= ($dayData['units'] ?? 1); $u++) {
                                    $c = $dayCells[$dsi][$u] ?? null;
                                    if ($c && $c['class'] !== 'slotFree') { $bestCell = $c; break; }
                                }
                                $cell = $bestCell;
                                break;
                            }
                        }
                        if (!$cell) $cell = ['class' => 'slotFree', 'booking' => null, 'isStart' => false, 'label' => ''];
                        $cls     = $cell['class'];
                        $booking = $cell['booking'];
                        $isStart = $cell['isStart'];
                        $isToday = ($dayData['date'] === $today);
                        ?>
                        <td class="agendaTdCell <?= htmlspecialchars($cls) ?> <?= $isToday ? 'agendaWeekCellToday' : '' ?>"
                            <?php if (($mode ?? booking::MODE_SLOT) !== booking::MODE_NIGHT): ?>
                                onclick="window.location.href='<?= $baseUrl . $pageId ?>/day?date=<?= $dayData['date'] ?>&amp;r=<?= urlencode($resId) ?>'"
                                title="<?= $isStart && $booking ? htmlspecialchars($booking['name'] ?? '') : 'Ouvrir la journée' ?>"
                                style="cursor:pointer;"
                            <?php endif; ?>>
                            <?php if ($isStart && $booking): ?>
                                <span class="agendaCellName"><?= htmlspecialchars($booking['name'] ?? '') ?></span>
                            <?php elseif ($cls === 'slotFree' && $isEditor): ?>
                                <span class="agendaCellFreeHint">+</span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
