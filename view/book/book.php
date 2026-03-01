<?php
/**
 * Vue réservation publique — Module Booking ZwiiCMS
 * ─────────────────────────────────────────────────
 * Formulaire de réservation visible par tous les visiteurs.
 * Le formulaire s'adapte automatiquement au MODE de la ressource sélectionnée :
 *   • slot  → date + heure
 *   • night → arrivée + départ + compteur nuits + option ménage + option vélo
 *   • flex  → date + période
 *
 * Variables disponibles (booking::$current) :
 *   visible   — tableau des ressources publiques
 *   preResId  — id ressource pré-sélectionnée (GET ?r=)
 *   preDate   — date pré-remplie (GET ?date=)
 *   preTime   — heure pré-remplie (GET ?time=)
 */

// ── Données de la vue ───────────────────────────────────────────────────────
$cur      = booking::$current;
$visible  = $cur['visible']  ?? [];
$preResId = $cur['preResId'] ?? (string)array_key_first($visible);
$preDate  = $cur['preDate']  ?? '';
$preTime  = $cur['preTime']  ?? '';
$preUnit  = (int)($cur['preUnit']  ?? 0);
$pageId   = $this->getUrl(0);

// Ressource affichée au chargement de la page
$selRes   = $visible[$preResId] ?? (reset($visible) ?: []);
$initMode = $selRes['mode'] ?? booking::MODE_SLOT;

/*
 * template::date() veut un timestamp (int) ou '' comme valeur.
 * Les dates GET sont des strings (ex: "2025-07-14") → on les convertit.
 */
$preDateTs = $preDate ? (int)strtotime($preDate) : '';
$preTimeTs = $preTime ? (int)strtotime('today ' . $preTime) : '';

// ── Ressource liée (ex: vélos) associée à la ressource nuit ────────────────
// On récupère l’objet lié préparé par le contrôleur (peut être non-public).
$linkedId     = (string)($cur['linkedResId'] ?? ($selRes['linked'] ?? ''));
$linkedResObj = $cur['linkedResObj'] ?? null;
?>

<div class="row">

    <!-- ═══ Formulaire ═══════════════════════════════════════════════════ -->
    <div class="<?= count($visible) > 1 ? 'col8' : 'col12' ?>">

        <?php if (empty($visible)): ?>
            <p style="font-style:italic;color:#94A5B0;padding:20px 0;text-align:center;">
                Aucune réservation disponible pour le moment.
            </p>
        <?php else: ?>

            <h3 style="margin-bottom:16px;">Demande de réservation</h3>

            <?php echo template::formOpen('bookForm'); ?>

                <?php /* ── Sélecteur ressource (si plusieurs disponibles) ── */ ?>
                <?php if (count($visible) > 1): ?>
                    <div class="row"><div class="col12">
                        <?php
                        $resOptions = [];
                        foreach ($visible as $rid => $rv) {
                            // On normalise au cas où une ancienne config contient des entités HTML
                            $lbl = html_entity_decode((string)($rv['label'] ?? $rid), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                            $resOptions[$rid] = $lbl;
                        }
                        echo template::select('bookResId', $resOptions, [
                            'label'    => 'Que souhaitez-vous réserver ?',
                            'selected' => $preResId,
                            'id'       => 'bookResId',
                            'before'   => false,
                        ]);
                        ?>
                    </div></div>
                <?php else: ?>
                    <?php echo template::hidden('bookResId', ['value' => $preResId, 'before' => false]); ?>
                <?php endif; ?>

                <?php // Unité pré-remplie (si réservation initiée depuis une case du calendrier) ?>
                <?php echo template::hidden('bookUnit', ['value' => ($preUnit > 0 ? (string)$preUnit : ''), 'id' => 'hidBookUnit', 'before' => false]); ?>

<?php /* ── Coordonnées visiteur ── */ ?>
                <div class="row">
                    <div class="col6">
                        <?php echo template::text('bookName', [
                            'label'       => 'Votre nom complet',
                            'required'    => true,
                            'placeholder' => 'Prénom NOM',
                            'before'      => false,
                        ]); ?>
                    </div>
                    <div class="col6">
                        <?php echo template::mail('bookEmail', [
                            'label'    => 'Adresse email',
                            'required' => false,
                            'before'   => false,
                        ]); ?>
                    </div>
                </div>
                <div class="row">
                    <div class="col6">
                        <?php echo template::text('bookPhone', [
                            'label'       => 'Téléphone',
                            'placeholder' => '06 00 00 00 00',
                            'required'    => true,
                            'before'      => false,
                        ]); ?>
                    </div>
                    <div class="col6">
                        <?php echo template::number('bookGuests', [
                            'label'  => htmlspecialchars($selRes['guestLabel'] ?? 'Nombre de personnes'),
                            'value'  => 1,
                            'min'    => 1,
                            'id'     => 'bookGuests',
                            'before' => false,
                        ]); ?>
                    </div>
                </div>

                <?php /* ═══════════════════════════════════════════════════════
                   ZONE DATES — 3 sections masquées/affichées par JS
                   selon le mode de la ressource sélectionnée.
                ═══════════════════════════════════════════════════════════ */ ?>
                <div id="bookDatesZone">

                    <?php /* ── SLOT : date + heure ─────────────────────── */ ?>
                    <div class="bookSection" id="bm_slot"
                         style="<?= $initMode !== booking::MODE_SLOT ? 'display:none' : '' ?>">
                        <div class="row">
                            <div class="col6">
                                <?php echo template::date('bookDate_slot', [
                                    'label'  => 'Date',
                                    'value'  => $preDateTs,
                                    'id'     => 'bookDate_slot',
                                    'name'   => 'bookDate',
                                    'before' => false,
                                ]); ?>
                            </div>
                            <div class="col6">
                                <?php echo template::date('bookTime_slot', [
                                    'label'  => 'Heure',
                                    'value'  => $preTimeTs,
                                    'type'   => 'time',
                                    'id'     => 'bookTime_slot',
                                    'name'   => 'bookTime',
                                    'before' => false,
                                ]); ?>
                            </div>
                        </div>
                    </div>

                    <?php /* ── NIGHT (GÎTE) ──────────────────────────────── */ ?>
                    <div class="bookSection" id="bm_night"
                         style="<?= $initMode !== booking::MODE_NIGHT ? 'display:none' : '' ?>">

                        <?php /* Dates arrivée / départ */ ?>
                        <div class="row">
                            <div class="col6">
                                <?php echo template::date('bookDate_night', [
                                    'label'  => "Date d'arrivée",
                                    'value'  => $preDateTs,
                                    'id'     => 'bookDate_night',
                                    'name'   => 'bookDate',
                                    'before' => false,
                                ]); ?>
                            </div>
                            <div class="col6">
                                <?php echo template::date('bookEndDate_night', [
                                    'label'  => 'Date de départ',
                                    'id'     => 'bookEndDate_night',
                                    'name'   => 'bookEndDate',
                                    'before' => false,
                                ]); ?>
                            </div>
                        </div>

                        <?php /* Compteur de nuits (mis à jour par JS) */ ?>
                        <div id="bookNights"
                             style="display:none;background:#EAF6EE;border:1px solid #27AE60;border-radius:5px;padding:8px 14px;margin:0 0 12px;color:#1a6b34;">
                            &#127769;&nbsp;<strong id="bookNightsNum">0</strong>&nbsp;<span id="bookNightsLbl">nuit(s)</span>
                            <span style="margin:0 8px;color:#94A5B0;">—</span>
                            &#128197;&nbsp;<strong id="bookDaysNum">0</strong>&nbsp;<span id="bookDaysLbl">jour(s)</span>
                        </div>

                        <?php /* Option ménage */ ?>
                        <div style="background:#F6F7F8;border:1px solid #D5DCE0;border-radius:5px;padding:10px 14px;margin-bottom:10px;">
                            <?php
                            /*
                             * template::checkbox($nameId, $value, $label, $attributes)
                             * $value = '1' (valeur envoyée si coché)
                             */
                            echo template::checkbox('bookCleaning', '1',
                                'Ajouter le forfait ménage de fin de séjour', [
                                    'id'     => 'bookCleaning',
                                    'before' => false,
                                ]);
                            ?>
                        </div>

                        <?php /* Option vélo (si ressource liée publique configurée) */ ?>
                        <?php if ($linkedResObj): ?>
                            <?php
                            $nUnits = max(1, (int)($linkedResObj['units'] ?? 1));
                            $pfx    = htmlspecialchars($linkedResObj['unitPrefix'] ?? 'unité');
                            ?>
                            <div style="background:#F6F7F8;border:1px solid #D5DCE0;border-radius:5px;padding:10px 14px;margin-bottom:10px;">
                                <?php
                                echo template::hidden('bookLinkedResId', ['value' => $linkedId, 'before' => false]);
                                echo template::number('bookLinkedQty', [
                                    'label'  => '&#128690;&nbsp;Nombre de ' . $pfx . ' à louer',
                                    'min'    => 0,
                                    'max'    => $nUnits,
                                    'value'  => max(0, (int)$guests),
                                    'id'     => 'bookLinkedQty',
                                    'before' => false,
                                ]);
                                ?>
                            </div>
                        <?php endif; ?>

                    </div><?php /* fin bm_night */ ?>

                    <?php /* ── FLEX : date + période ───────────────────── */ ?>
                    <div class="bookSection" id="bm_flex"
                         style="<?= $initMode !== booking::MODE_FLEX ? 'display:none' : '' ?>">
                        <div class="row">
                            <div class="col6">
                                <?php echo template::date('bookDate_flex', [
                                    'label'  => 'Date',
                                    'value'  => $preDateTs,
                                    'id'     => 'bookDate_flex',
                                    'name'   => 'bookDate',
                                    'before' => false,
                                ]); ?>
                            </div>
                            <div class="col6">
                                <?php echo template::select('bookPeriod', [
                                    'half'    => '1/2 journée (5h)',
                                    'fullday' => 'Journée complète',
                                    'hours'   => 'Nombre d’heures',
                                    'slot'    => 'Créneau (heure)',
                                    'range'   => 'Plusieurs jours',
                                ], [
                                    'label'  => 'Période',
                                    'id'     => 'bookPeriod',
                                    'before' => false,
                                ]); ?>
                            </div>
                        </div>
                        
<?php $selUnits = max(1, (int)($selRes['units'] ?? 1)); ?>
<?php if ($selUnits > 1): ?>
<div class="row">
    <div class="col6">
        <?php echo template::number('bookQty', [
            'label'  => 'Quantité à louer',
            'min'    => 1,
            'max'    => $selUnits,
            'value'  => 1,
            'id'     => 'bookQty',
            'before' => false,
        ]); ?>
    </div>
    <div class="col6"></div>
</div>
<?php else: ?>
    <?php echo template::hidden('bookQty', ['value' => 1, 'before' => false]); ?>
<?php endif; ?>

<div class="row" id="flexHalfRow" style="display:none;">
                            <div class="col12" style="background:#F6F7F8;border:1px solid #D5DCE0;border-radius:5px;padding:10px 14px;margin:0 0 10px;">
                                <label style="display:block;font-weight:600;margin-bottom:6px;">Moment</label>
                                <label style="margin-right:14px;">
                                    <input type="radio" name="bookHalfPart" value="am" id="bookHalfAm" checked>
                                    Matin
                                </label>
                                <label>
                                    <input type="radio" name="bookHalfPart" value="pm" id="bookHalfPm">
                                    Après-midi
                                </label>
                            </div>
                        </div>

                        <div class="row" id="flexHoursRow" style="display:none;">
                            <div class="col6">
                                <?php echo template::date('bookTime_hours', [
                                    'label'  => 'Heure de début',
                                    'type'   => 'time',
                                    'id'     => 'bookTime_hours',
                                    'name'   => 'bookTime',
                                    'before' => false,
                                ]); ?>
                            </div>
                            <div class="col6">
                                <?php echo template::number('bookHours', [
                                    'label'  => 'Nombre d’heures',
                                    'min'    => 1,
                                    'max'    => 24,
                                    'value'  => 1,
                                    'id'     => 'bookHours',
                                    'before' => false,
                                ]); ?>
                            </div>
                        </div>

                        <div class="row" id="flexSlotRow" style="display:none;">
                            <div class="col6">
                                <?php echo template::date('bookTime_flex', [
                                    'label'  => 'Heure début',
                                    'type'   => 'time',
                                    'id'     => 'bookTime_flex',
                                    'name'   => 'bookTime',
                                    'before' => false,
                                ]); ?>
                            </div>
                            <div class="col6">
                                <?php echo template::date('bookEndTime_flex', [
                                    'label'  => 'Heure fin',
                                    'type'   => 'time',
                                    'id'     => 'bookEndTime_flex',
                                    'name'   => 'bookEndTime',
                                    'before' => false,
                                ]); ?>
                            </div>
                        </div>
                        <div class="row" id="flexEndDateRow" style="display:none;">
                            <div class="col12">
                                <?php echo template::date('bookEndDate_flex', [
                                    'label'  => 'Date de fin',
                                    'id'     => 'bookEndDate_flex',
                                    'name'   => 'bookEndDate',
                                    'before' => false,
                                ]); ?>
                            </div>
                        </div>
                    </div><?php /* fin bm_flex */ ?>

                </div><?php /* fin #bookDatesZone */ ?>

                <?php /* ── Message libre ── */ ?>
                <div class="row"><div class="col12">
                    <?php echo template::textarea('bookNotes', [
                        'label'       => 'Message / remarques',
                        'placeholder' => "Demandes particulières\xe2\x80\xa6",
                        'before'      => false,
                    ]); ?>
                </div></div>

                <?php /* ── Envoi ── */ ?>
                <div class="row"><div class="col12">
                    <?php echo template::submit('bookSubmit', [
                        'value' => 'Envoyer ma demande',
                        'class' => 'buttonGreen',
                    ]); ?>
                </div></div>

            <?php echo template::formClose(); ?>

        <?php endif; ?>
    </div>

    <!-- ═══ Info-bulle colonne droite (si plusieurs ressources) ═════════ -->
    <?php if (count($visible) > 1): ?>
    <div class="col4">
        <div class="block" style="box-shadow:0 1px 4px rgba(0,0,0,.08);">
            <h4 id="bookInfoTitle" style="font-weight:bold;margin-bottom:8px;">
                <?= htmlspecialchars(html_entity_decode((string)($selRes['label'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?>
            </h4>
            <p style="font-size:.9em;color:#50616C;">
                Remplissez le formulaire et envoyez votre demande.<br>
                Nous vous répondrons rapidement.
            </p>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php
/*
 * Passer les données des ressources à JS pour :
 * 1. Adapter le formulaire quand l'utilisateur change de ressource
 * 2. Mettre à jour les options vélo selon la ressource choisie
 */
$jsRes = [];
foreach ($visible as $rid => $rv) {
    $lnkId  = $rv['linked'] ?? '';
    $lnkObj = (!empty($lnkId) && isset($visible[$lnkId])) ? $visible[$lnkId] : null;
    $bikes  = [];
    if ($lnkObj) {
        $nu  = max(1, (int)($lnkObj['units'] ?? 1));
        $pfx = $lnkObj['unitPrefix'] ?? 'Vélo';
        for ($u = 1; $u <= $nu; $u++) {
            $bikes[] = ['v' => $lnkId . ':' . $u, 'l' => $pfx . ' ' . $u];
        }
    }
    $jsRes[$rid] = [
        'mode'  => $rv['mode']  ?? booking::MODE_SLOT,
        'label' => html_entity_decode((string)($rv['label'] ?? $rid), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'bikes' => $bikes,
    ];
}
?>
<script>
/* Données des ressources (PHP → JS) */
var bookRes = <?= json_encode($jsRes, JSON_UNESCAPED_UNICODE) ?>;

/* ═══════════════════════════════════════════════════════════════════════
   CHANGEMENT DE RESSOURCE
   Met à jour :
     – la section de dates (slot / night / flex)
     – le bloc vélo si mode night
     – le titre panneau info
═══════════════════════════════════════════════════════════════════════ */
(function () {
    var sel = document.getElementById('bookResId');
    if (!sel) return;

    function setSectionEnabled(id, on) {
        var el = document.getElementById(id);
        if (!el) return;
        el.querySelectorAll('input,select,textarea').forEach(function(inp){
            inp.disabled = !on;
        });
    }

    function applyResource(rid) {
        var r = bookRes[rid];
        if (!r) return;

        /* Masquer toutes les sections, afficher la bonne */
        ['slot','night','flex'].forEach(function(m) {
            var el = document.getElementById('bm_' + m);
            if (el) el.style.display = (m === r.mode) ? '' : 'none';
        });

        // Éviter les collisions POST : désactiver les champs des sections masquées
        setSectionEnabled('bm_slot',  r.mode === 'slot');
        setSectionEnabled('bm_night', r.mode === 'night');
        setSectionEnabled('bm_flex',  r.mode === 'flex');

        if (r.mode === 'flex' && typeof window.bookingApplyFlexPeriod === 'function') {
            window.bookingApplyFlexPeriod();
        }

        /* Mettre à jour le bloc vélo */
        updateBikes(r.bikes || []);

        /* Panneau info */
        var hidU = document.getElementById('hidBookUnit');
        if (hidU) hidU.value = '';

        var t = document.getElementById('bookInfoTitle');
        if (t) t.textContent = r.label;
    }

    sel.addEventListener('change', function () { applyResource(this.value); });
    applyResource(sel.value); /* init au chargement */
})();


/* ═══════════════════════════════════════════════════════════════════════
   FLEX — sous-choix de période
   Affiche uniquement les champs utiles, et désactive les autres pour éviter
   les collisions / validations incohérentes.
═══════════════════════════════════════════════════════════════════════ */
(function () {
    var periodSel = document.getElementById('bookPeriod');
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
        toggleRow('flexHalfRow',   v === 'half');
        toggleRow('flexHoursRow',  v === 'hours');
        toggleRow('flexSlotRow',   v === 'slot');
        toggleRow('flexEndDateRow',v === 'range');
    }

    window.bookingApplyFlexPeriod = applyFlex;

    periodSel.addEventListener('change', applyFlex);
    applyFlex(); // init
})();

;

/* ═══════════════════════════════════════════════════════════════════════
   COMPTEUR DE NUITS
   Calcule et affiche le nombre de nuits entre arrivée et départ.
═══════════════════════════════════════════════════════════════════════ */
(function () {
    var arr  = document.getElementById('bookDate_night');
    var dep  = document.getElementById('bookEndDate_night');
    var box  = document.getElementById('bookNights');
    var num  = document.getElementById('bookNightsNum');
    var lbl  = document.getElementById('bookNightsLbl');
    var dnum = document.getElementById('bookDaysNum');
    var dlbl = document.getElementById('bookDaysLbl');
    if (!arr || !dep || !box) return;

    function refresh() {
        if (!arr.value || !dep.value) { box.style.display = 'none'; return; }
        var n = Math.round((new Date(dep.value) - new Date(arr.value)) / 86400000);
        if (n <= 0) { box.style.display = 'none'; return; }
        num.textContent = n;
        lbl.textContent = n > 1 ? 'nuits' : 'nuit';
        if (dnum && dlbl) {
            var d = n + 1;
            dnum.textContent = d;
            dlbl.textContent = d > 1 ? 'jours' : 'jour';
        }
        box.style.display = '';
    }

    arr.addEventListener('change', refresh);
    dep.addEventListener('change', refresh);
    refresh();
})();

/* ═══════════════════════════════════════════════════════════════════════
   FLEX — affichage conditionnel des champs heure / date fin
═══════════════════════════════════════════════════════════════════════ */
(function () {
    var p  = document.getElementById('bookPeriod');
    var hr = document.getElementById('flexHalfRow');
    var tr = document.getElementById('flexSlotRow');
    var xr = document.getElementById('flexHoursRow');
    var er = document.getElementById('flexEndDateRow');
    if (!p || !er) return;

    function setDisabled(id, on) {
        var el = document.getElementById(id);
        if (!el) return;
        el.querySelectorAll('input,select,textarea').forEach(function(inp){ inp.disabled = !on; });
    }

    function upd() {
        var v = p.value;
        if (hr) hr.style.display = (v === 'half') ? '' : 'none';
        if (xr) xr.style.display = (v === 'hours') ? '' : 'none';
        if (tr) tr.style.display = (v === 'slot' || v === 'range') ? '' : 'none';
        er.style.display = (v === 'range') ? '' : 'none';

        // Désactiver les champs non utilisés (évite les collisions)
        setDisabled('flexHalfRow',  v === 'half');
        setDisabled('flexHoursRow', v === 'hours');
        setDisabled('flexSlotRow',  (v === 'slot' || v === 'range'));
        setDisabled('flexEndDateRow', v === 'range');
    }

    p.addEventListener('change', upd);
    upd();
})();
</script>

<script>
(function(){
  var sel = document.getElementById('bookResId');
  if (sel) {
    sel.addEventListener('change', function(){
      try {
        var url = new URL(window.location.href);
        url.searchParams.set('r', sel.value);
        // On conserve date/time/unit si présents (utile quand on clique depuis un calendrier)
        window.location.href = url.toString();
      } catch (e) {
        window.location.href = '?r=' + encodeURIComponent(sel.value);
      }
    });
    return;
  }

  // Single-resource : on désactive les champs non pertinents
  var mode = '<?= $initMode ?>';
  function en(id,on){
    var el=document.getElementById(id);
    if(!el) return;
    el.querySelectorAll('input,select,textarea').forEach(function(inp){inp.disabled=!on;});
  }
  en('bm_slot', mode==='slot');
  en('bm_night', mode==='night');
  en('bm_flex', mode==='flex');
})();
</script>

