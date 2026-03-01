<?php
/**
 * Vue journalière — Module Agenda ZwiiCMS
 *
 * Affiche la grille heure par heure (ou créneau par créneau) pour une journée.
 * Permet à l'éditeur de créer une réservation directement depuis cette vue.
 *
 * Données dans booking::$current :
 *   resId   — ID de la ressource
 *   date    — date affichée (YYYY-MM-DD)
 *   dayTs   — timestamp Unix du début de journée
 *   visible — ressources accessibles
 *   res     — config de la ressource (label, mode, units, unitPrefix…)
 *   slots   — timestamps des lignes de la grille
 *   cells   — tableau [slotIndex][unitNo] → {class, label, booking, isStart}
 *   units   — nombre de colonnes (unités)
 */

// ── Raccourcis ─────────────────────────────────────────────────────────────
$cur     = booking::$current;
$res     = $cur['res']     ?? [];
$slots   = $cur['slots']   ?? [];
$cells   = $cur['cells']   ?? [];
$units   = (int)($cur['units'] ?? 1);
$resId   = $cur['resId']   ?? '';
$date    = $cur['date']    ?? date('Y-m-d');
$dayTs   = $cur['dayTs']   ?? strtotime($date . ' 00:00');
$visible = $cur['visible'] ?? [];

$mode    = $res['mode']       ?? booking::MODE_SLOT;
$prefix  = $res['unitPrefix'] ?? 'Unité';
$baseUrl = helper::baseUrl();
$pageId  = $this->getUrl(0);

$isEditor = $this->isConnected() && ($this->getUser('role') >= common::ROLE_EDITOR);

// Navigation temporelle
$prevDate = date('Y-m-d', $dayTs - 86400);
$nextDate = date('Y-m-d', $dayTs + 86400);
$dayLabel = helper::dateUTF8('%A %d %B %Y', $dayTs, 'fr_FR');

// Config pour JS
$jsConfig = json_encode([
    'baseUrl' => $baseUrl,
    'pageId'  => $pageId,
    'mode'    => $mode,
    'isFlex'  => ($mode === booking::MODE_FLEX),
]);

// Ressource liée éventuelle
$linkedId  = $res['linked'] ?? '';
$linkedRes = null;
if ($linkedId) {
    $allRes    = booking::$config['resources'] ?? [];
    $linkedRes = $allRes[$linkedId] ?? null;
}
?>

<?php /* ── Barre de navigation ─────────────────────────────────────────── */ ?>
<div class="agendaNavBar row">
    <div class="col4">
        <?php if (count($visible) > 1): ?>
            <form method="get" style="margin:0;display:inline;">
                <input type="hidden" name="date" value="<?= htmlspecialchars($date) ?>">
                <select name="r" onchange="this.form.submit()">
                    <?php foreach ($visible as $rid => $rv): ?>
                        <option value="<?= htmlspecialchars($rid) ?>"
                            <?= ($rid === $resId ? 'selected' : '') ?>>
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
        <a href="<?= $baseUrl . $pageId ?>/day?date=<?= $prevDate ?>&amp;r=<?= urlencode($resId) ?>"
           class="button agendaBtnNav">&#8249;</a>
        <span class="agendaCurrentDate"><?= $dayLabel ?></span>
        <a href="<?= $baseUrl . $pageId ?>/day?date=<?= $nextDate ?>&amp;r=<?= urlencode($resId) ?>"
           class="button agendaBtnNav">&#8250;</a>
    </div>

    <div class="col4 agendaViewLinks">
        <?php if (date('Y-m-d') !== $date): ?>
            <a href="<?= $baseUrl . $pageId ?>/day?date=<?= date('Y-m-d') ?>&amp;r=<?= urlencode($resId) ?>"
               class="button agendaBtnToday">Aujourd'hui</a>
        <?php endif; ?>
        <a href="<?= $baseUrl . $pageId ?>?view=month&amp;y=<?= date('Y', $dayTs) ?>&amp;m=<?= date('n', $dayTs) ?>&amp;r=<?= urlencode($resId) ?>" class="button agendaBtnView">Mois</a>
        <a href="<?= $baseUrl . $pageId ?>/week?date=<?= $date ?>&amp;r=<?= urlencode($resId) ?>" class="button agendaBtnView">Semaine</a>
        <?php if (!$isEditor): ?>
            <a href="<?= $baseUrl . $pageId ?>/book?r=<?= urlencode($resId) ?>" class="button agendaBtnBook">Réserver</a>
        <?php endif; ?>
    </div>
</div>

<div class="row">

    <?php /* ── Grille journalière ──────────────────────────────────────── */ ?>
    <div class="<?= $isEditor ? 'col8' : 'col12' ?> agendaGridWrapper">
        <?php if (empty($slots)): ?>
            <p class="agendaEmpty">Aucun créneau disponible pour cette journée.</p>
        <?php else: ?>
            <div class="tableWrapper">
                <table class="table agendaGrid">
                    <thead>
                        <tr>
                            <th class="agendaThTime"><?= $mode === booking::MODE_NIGHT ? 'Séjour' : 'Heure' ?></th>
                            <?php for ($u = 1; $u <= $units; $u++): ?>
                                <th class="agendaThUnit"><?= htmlspecialchars($prefix) ?>&nbsp;<?= $u ?></th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($slots as $si => $slotTs): ?>
                            <tr class="agendaRow">
                                <td class="agendaTdTime">
                                    <?= ($mode === booking::MODE_NIGHT)
                                        ? htmlspecialchars(helper::dateUTF8('%d/%m', $slotTs, 'fr_FR'))
                                        : (date('G', $slotTs) . 'h' . date('i', $slotTs)) ?>
                                    <?php
                                        $occ = 0;
                                        for ($uu = 1; $uu <= $units; $uu++) {
                                            $cc = $cells[$si][$uu]['class'] ?? 'slotFree';
                                            if ($cc !== 'slotFree') $occ++;
                                        }
                                        if ($occ > 0) echo ' <span style="font-size:.8em;color:#94A5B0;margin-left:6px;">' . $occ . '/' . $units . '</span>';
                                    ?>
                                </td>
                                <?php for ($u = 1; $u <= $units; $u++):
                                    $cell    = $cells[$si][$u] ?? ['class' => 'slotFree', 'label' => '', 'booking' => null, 'isStart' => false];
                                    $cls     = $cell['class'];
                                    $booking = $cell['booking'];
                                    $isStart = $cell['isStart'];
                                ?>
                                    <td class="agendaTdCell <?= htmlspecialchars($cls) ?>"
                                        <?php if ($isEditor && $cls === 'slotFree'): ?>
                                            onclick="agendaFillForm('<?= htmlspecialchars($resId) ?>',<?= $u ?>,'<?= date('Y-m-d', $slotTs) ?>','<?= date('H:i', $slotTs) ?>')"
                                            title="Créer une réservation"
                                        <?php elseif (!$isEditor && $cls === 'slotFree' && ($mode ?? booking::MODE_SLOT) === booking::MODE_SLOT): ?>
                                            onclick="window.location.href='<?= $baseUrl . $pageId ?>/book?r=<?= urlencode($resId) ?>&amp;date=<?= date('Y-m-d', $slotTs) ?>&amp;time=<?= date('H:i', $slotTs) ?>&amp;unit=<?= $u ?>'"
                                            title="Réserver ce créneau"
                                        <?php elseif ($booking && $isEditor): ?>
                                            onclick="agendaShowDetail(<?= htmlspecialchars(json_encode($booking)) ?>)"
                                            title="Voir la réservation"
                                        <?php endif; ?>>
                                        <?php if ($isStart && $booking): ?>
                                            <span class="agendaCellName"><?= htmlspecialchars($booking['name'] ?? '') ?></span>
                                            <?php if (!empty($booking['guests'])): ?>
                                                <span class="agendaCellGuests"><?= (int)$booking['guests'] ?>&nbsp;<?= htmlspecialchars($res['guestLabel'] ?? 'pers.') ?></span>
                                            <?php endif; ?>
                                            <?php if ($mode === booking::MODE_NIGHT && !empty($booking['cleaning'])): ?>
                                                <span class="agendaCellBadge" title="Ménage">🧹</span>
                                            <?php endif; ?>
                                        <?php elseif ($cls === 'slotFree' && $isEditor): ?>
                                            <span class="agendaCellFreeHint">+</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endfor; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php /* ── Panneau admin ───────────────────────────────────────────── */ ?>
    <?php if ($isEditor): ?>
    <div class="col4 agendaSidebar">

        <?php /* Formulaire de création rapide */ ?>
        <div class="block agendaFormBlock">
            <h4>Nouvelle réservation</h4>
            <?php echo template::formOpen('agendaQuickForm'); ?>
                <?php echo template::hidden('qResId', ['value' => $resId, 'before' => false]); ?>

                <div class="row">
                    <div class="col12">
                        <?php echo template::text('qName', [
                            'label'       => 'Nom du client',
                            'required'    => true,
                            'placeholder' => 'Prénom Nom',
                            'id'          => 'qName',
                            'before'      => false,
                        ]); ?>
                    </div>
                </div>

                
                <div class="row">
                    <div class="col6">
                        <?php echo template::mail('qEmail', [
                            'label'     => 'Email (optionnel)',
                            'required'  => false,
                            'before'    => false,
                        ]); ?>
                    </div>
                    <div class="col6">
                        <?php echo template::text('qPhone', [
                            'label'       => 'Téléphone',
                            'required'    => true,
                            'placeholder' => '06 00 00 00 00',
                            'before'      => false,
                        ]); ?>
                    </div>
                </div>
<?php /* Champs date selon le mode */ ?>
                <?php if ($mode === booking::MODE_SLOT): ?>
                    <div class="row">
                        <div class="col6">
                            <?php echo template::date('qDate', [
                                'label'  => 'Date',
                                'value'  => $dayTs,   // timestamp entier requis par template::date()
                                'id'     => 'qDate',
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col6">
                            <?php echo template::date('qTime', [
                                'label'  => 'Heure',
                                'type'   => 'time',
                                'id'     => 'qTime',
                                'before' => false,
                            ]); ?>
                        </div>
                    </div>

                <?php elseif ($mode === booking::MODE_NIGHT): ?>
                    <div class="row">
                        <div class="col6">
                            <?php echo template::date('qDate', [
                                'label'  => 'Arrivée',
                                'value'  => $dayTs,   // timestamp entier requis par template::date()
                                'id'     => 'qDate',
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col6">
                            <?php echo template::date('qEndDate', [
                                'label'  => 'Départ',
                                'id'     => 'qEndDate',
                                'before' => false,
                            ]); ?>
                        </div>
                    </div>

                <?php else: /* MODE_FLEX */ ?>
                    <div class="row">
                        <div class="col6">
                            <?php echo template::date('qDate', [
                                'label'  => 'Date début',
                                'value'  => $dayTs,   // timestamp entier requis par template::date()
                                'id'     => 'qDate',
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col6">
                            <?php echo template::select('qPeriod', [
                                'half'    => '1/2 journée (5h)',
                                'fullday' => 'Journée complète',
                                'hours'   => 'Nombre d’heures',
                                'slot'    => 'Créneau (heure)',
                                'range'   => 'Plusieurs jours',
                            ], [
                                'label'  => 'Période',
                                'id'     => 'qPeriod',
                                'before' => false,
                            ]); ?>
                        </div>
                    
<?php if ($units > 1): ?>
<div class="row">
    <div class="col6">
        <?php echo template::number('qQty', [
            'label'  => 'Quantité à louer',
            'min'    => 1,
            'max'    => $units,
            'value'  => 1,
            'id'     => 'qQty',
            'before' => false,
        ]); ?>
    </div>
    <div class="col6"></div>
</div>
<?php else: ?>
    <?php echo template::hidden('qQty', ['value' => 1, 'before' => false]); ?>
<?php endif; ?>

</div>
                    <div class="row" id="qHalfRow" style="display:none;">
                        <div class="col12" style="background:#F6F7F8;border:1px solid #D5DCE0;border-radius:5px;padding:10px 14px;margin:0 0 10px;">
                            <label style="display:block;font-weight:600;margin-bottom:6px;">Moment</label>
                            <label style="margin-right:14px;">
                                <input type="radio" name="qHalfPart" value="am" checked>
                                Matin
                            </label>
                            <label>
                                <input type="radio" name="qHalfPart" value="pm">
                                Après-midi
                            </label>
                        </div>
                    </div>

                    <div class="row" id="qHoursRow" style="display:none;">
                        <div class="col6">
                            <?php echo template::date('qTime_hours', [
                                'label'  => 'Heure de début',
                                'type'   => 'time',
                                'id'     => 'qTime_hours',
                                'name'   => 'qTime',
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col6">
                            <?php echo template::number('qHours', [
                                'label'  => 'Nombre d’heures',
                                'min'    => 1,
                                'max'    => 24,
                                'value'  => 1,
                                'id'     => 'qHours',
                                'before' => false,
                            ]); ?>
                        </div>
                    </div>

                    <div class="row" id="qTimeRow" style="display:none;">
                        <div class="col6">
                            <?php echo template::date('qTime', [
                                'label'  => 'Heure début',
                                'type'   => 'time',
                                'id'     => 'qTime',
                                'before' => false,
                            ]); ?>
                        </div>
                        <div class="col6">
                            <?php echo template::date('qEndTime', [
                                'label'  => 'Heure fin',
                                'type'   => 'time',
                                'id'     => 'qEndTime',
                                'before' => false,
                            ]); ?>
                        </div>
                    </div>
                    <div class="row" id="qEndDateRow" style="display:none;">
                        <div class="col12">
                            <?php echo template::date('qEndDate', [
                                'label'  => 'Date fin (multi-jours)',
                                'id'     => 'qEndDate',
                                'before' => false,
                            ]); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col6">
                        <?php
                        $unitOptions = [];
                        for ($u = 1; $u <= $units; $u++) $unitOptions[$u] = $prefix . ' ' . $u;
                        echo template::select('qUnit', $unitOptions, [
                            'label'  => $prefix,
                            'id'     => 'qUnit',
                            'before' => false,
                        ]);
                        ?>
                    </div>
                    <div class="col6">
                        <?php echo template::number('qGuests', [
                            'label'  => $res['guestLabel'] ?? 'Personnes',
                            'value'  => 1,
                            'min'    => 1,
                            'id'     => 'qGuests',
                            'before' => false,
                        ]); ?>
                    </div>
                </div>

                <?php if ($mode === booking::MODE_NIGHT): ?>
                    <div class="row">
                        <div class="col12">
                            <?php
                            // Signature correcte : checkbox(nameId, value, label, attributes)
                            echo template::checkbox('qCleaning', '1', 'Option ménage', [
                                'id'     => 'qCleaning',
                                'before' => false,
                            ]);
                            ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col12">
                        <?php echo template::textarea('qNotes', [
                            'label'       => 'Notes internes',
                            'placeholder' => 'Demandes spéciales…',
                            'id'          => 'qNotes',
                            'before'      => false,
                        ]); ?>
                    </div>
                </div>

                <?php /* Ressource liée */ ?>
                <?php if ($linkedRes): ?>
                    <hr>
                    <p style="font-size:.9em;color:#50616C;">
                        Option : <strong><?= htmlspecialchars($linkedRes['label'] ?? $linkedId) ?></strong>
                    </p>
                    <div class="row">
                        <div class="col12">
                            <?php
                            $lUnits = max(1, (int)($linkedRes['units'] ?? 1));
                            $lPfx   = $linkedRes['unitPrefix'] ?? 'Unité';
                            echo template::hidden('qLinked', ['value' => $linkedId, 'before' => false]);
                            echo template::number('qLinkedQty', [
                                'label'  => 'Nombre de ' . htmlspecialchars($lPfx),
                                'min'    => 0,
                                'max'    => $lUnits,
                                'value'  => 0,
                                'id'     => 'qLinkedQty',
                                'before' => false,
                            ]);
                            ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col12">
                        <?php echo template::submit('qSubmit', [
                            'value' => 'Enregistrer',
                            'class' => 'buttonGreen',
                        ]); ?>
                    </div>
                </div>
            <?php echo template::formClose(); ?>
        </div>

        <?php /* Panneau de détail réservation (masqué par défaut) */ ?>
        <div class="block agendaDetailBlock" id="agendaDetailBlock" style="display:none;">
            <h4>Détail de la réservation</h4>
            <div id="agendaDetailContent"></div>
            <div class="row"><div class="col12">
                <form id="agendaFormConfirm" method="post" action="">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                    <button type="submit" class="button buttonGreen">✔ Confirmer</button>
                </form>
            </div></div>
            <div class="row"><div class="col12">
                <form id="agendaFormCancel" method="post" action="">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                    <button type="submit" class="button" style="background:#F39C12;color:#fff;">✘ Annuler</button>
                </form>
            </div></div>
            <div class="row"><div class="col12">
                <form id="agendaFormDelete" method="post" action="" onsubmit="return confirm('Supprimer définitivement ?')">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                    <button type="submit" class="button buttonRed">🗑 Supprimer</button>
                </form>
            </div></div>
            <div class="row"><div class="col12">
                <button type="button" class="button" onclick="agendaCloseDetail()">← Retour</button>
            </div></div>
        </div>

    </div>
    <?php endif; /* fin isEditor */ ?>

</div>

<script>
var agendaCfg = <?= $jsConfig ?>;

/* Pré-remplit le formulaire au clic sur un créneau libre */
function agendaFillForm(resId, unit, date, time) {
    var f = document.getElementById('qResId'); if(f) f.value = resId;
    var u = document.getElementById('qUnit');  if(u) u.value = unit;
    var d = document.getElementById('qDate');  if(d) d.value = date;
    var t = document.getElementById('qTime');  if(t) t.value = time;
    agendaCloseDetail();
    var n = document.getElementById('qName'); if(n) n.focus();
}

/* Affiche le détail d'une réservation existante */
function agendaShowDetail(b) {
    var base = agendaCfg.baseUrl + agendaCfg.pageId + '/';
    var s = new Date(b.start * 1000), e = new Date(b.end * 1000);
    var fmt = function(d){ return d.toLocaleDateString('fr-FR')+' '+d.toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'}); };
    var lbl = {pending:'⏳ En attente', confirmed:'✔ Confirmée', cancelled:'✘ Annulée'};
    var h = '<p><strong>Client :</strong> '+esc(b.name||'—')+'</p>';
    h += '<p><strong>Du :</strong> '+fmt(s)+'</p>';
    h += '<p><strong>Au :</strong> '+fmt(e)+'</p>';
    if(b.qty && b.qty>1){
        var ul = Array.isArray(b.units)? b.units.join(',') : '';
        h += '<p><strong>Quantité :</strong> ×'+b.qty+(ul?(' <span style="font-size:.85em;color:#94A5B0;">(' + esc(ul) + ')</span>'):'')+'</p>';
    } else if(b.unit){
        h += '<p><strong>Unité :</strong> '+b.unit+'</p>';
    }

    if(b.guests) h += '<p><strong>Personnes :</strong> '+b.guests+'</p>';
    if(b.phone)  h += '<p><strong>Tél. :</strong> '+esc(b.phone)+'</p>';
    if(b.email)  h += '<p><strong>Email :</strong> '+esc(b.email)+'</p>';
    if(b.notes)  h += '<p><strong>Notes :</strong> '+esc(b.notes)+'</p>';
    h += '<p><strong>Statut :</strong> <span class="agendaStatus agendaStatus-'+b.status+'">'+(lbl[b.status]||b.status)+'</span></p>';
    document.getElementById('agendaDetailContent').innerHTML = h;
    var fC = document.getElementById('agendaFormConfirm');
    var fA = document.getElementById('agendaFormCancel');
    var fD = document.getElementById('agendaFormDelete');
    if (fC) fC.action = base+'confirm/'+b.id;
    if (fA) fA.action = base+'cancel/' +b.id;
    if (fD) fD.action = base+'delete/' +b.id;
    document.getElementById('agendaDetailBlock').style.display = 'block';
    var fb = document.querySelector('.agendaFormBlock'); if(fb) fb.style.display = 'none';
}

function agendaCloseDetail() {
    var db = document.getElementById('agendaDetailBlock'); if(db) db.style.display='none';
    var fb = document.querySelector('.agendaFormBlock');   if(fb) fb.style.display='block';
}

function esc(s) {
    var d = document.createElement('div');
    d.appendChild(document.createTextNode(s));
    return d.innerHTML;
}

<?php if ($mode === booking::MODE_FLEX): ?>
(function(){
    var p = document.getElementById('qPeriod');
    var hr = document.getElementById('qHalfRow');
    var xr = document.getElementById('qHoursRow');
    var tr = document.getElementById('qTimeRow');
    var er = document.getElementById('qEndDateRow');
    if(!p) return;

    function setDisabled(id, on) {
        var el = document.getElementById(id);
        if(!el) return;
        el.querySelectorAll('input,select,textarea').forEach(function(inp){ inp.disabled = !on; });
    }

    function upd(){
        var v=p.value;
        if (hr) hr.style.display=(v==='half')?'':'none';
        if (xr) xr.style.display=(v==='hours')?'':'none';
        if (tr) tr.style.display=(v==='slot'||v==='range')?'':'none';
        if (er) er.style.display=(v==='range')?'':'none';

        setDisabled('qHalfRow',  v==='half');
        setDisabled('qHoursRow', v==='hours');
        setDisabled('qTimeRow',  (v==='slot'||v==='range'));
        setDisabled('qEndDateRow', v==='range');
    }
    p.addEventListener('change', upd); upd();
})();
<?php endif; ?>

<?php if ($linkedRes): ?>
(function(){
    var r = document.getElementById('qLinkedQty');
    var hi = document.getElementById('qLinked');
    if(!r) return;
    r.addEventListener('change', function(){
        var p = this.value.split(':');
        hi.value = p[0]||''; hu.value = p[1]||'';
    });
})();
<?php endif; ?>


/* ═══════════════════════════════════════════════════════════════════════
   QUICK ADD — MODE FLEX : sous-choix (1/2 journée, journée, heures, créneau, plusieurs jours)
═══════════════════════════════════════════════════════════════════════ */
(function () {
    var periodSel = document.getElementById('qPeriod');
    if (!periodSel) return;

    function toggleRow(rowId, on) {
        var row = document.getElementById(rowId);
        if (!row) return;
        row.style.display = on ? '' : 'none';
        row.querySelectorAll('input,select,textarea').forEach(function (inp) {
            inp.disabled = !on;
        });
    }

    function applyFlex() {
        var v = periodSel.value || 'half';
        toggleRow('qHalfRow',    v === 'half');
        toggleRow('qHoursRow',   v === 'hours');
        toggleRow('qTimeRow',    v === 'slot');
        toggleRow('qEndDateRow', v === 'range');
    }

    periodSel.addEventListener('change', applyFlex);
    applyFlex(); // init

    // Si l'employé clique sur un créneau libre → on bascule automatiquement en "Créneau (heure)"
    var _fill = window.agendaFillForm;
    window.agendaFillForm = function(resId, unit, date, time) {
        try {
            _fill(resId, unit, date, time);
            if (time && periodSel) { periodSel.value = 'slot'; applyFlex(); }
        } catch (e) {}
    };
})();</script>