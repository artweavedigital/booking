<?php
/**
 * Vue mensuelle — Module Agenda ZwiiCMS
 *
 * Affiche un calendrier de type "grille mois" avec les réservations.
 * Données disponibles dans self::$current :
 *   resId   — ID de la ressource courante
 *   visible — ressources accessibles à cet utilisateur
 *   res     — configuration de la ressource courante
 *
 * Données dans self::$calendars :
 *   Tableau d'événements : { date, time, eventName, className, metaText, details }
 *   Rendu par le vendor animated-calendar (AgendaCalendar.init)
 */

// ── Raccourcis ─────────────────────────────────────────────────────────────
$cur      = booking::$current;
$res      = $cur['res']     ?? [];
$resId    = $cur['resId']   ?? '';
$visible  = $cur['visible'] ?? [];
$events   = booking::$calendars;     // événements du mois (chargés par le contrôleur)

$baseUrl  = helper::baseUrl();
$pageId   = $this->getUrl(0);
$isEditor = $this->isConnected() && ($this->getUser('role') >= common::ROLE_EDITOR);
$showMonthQuickAdd = !empty(booking::$config['showMonthQuickAdd']);
$mode     = $res['mode'] ?? booking::MODE_SLOT;

// Mois et année à afficher (depuis l'URL ou aujourd'hui)
$year  = (isset($_GET['y']) && ctype_digit($_GET['y'])) ? (int)$_GET['y'] : (int)date('Y');
$month = (isset($_GET['m']) && ctype_digit($_GET['m'])) ? (int)$_GET['m'] : (int)date('n');
$month = max(1, min(12, $month));
?>

<?php /* ── Barre de navigation ─────────────────────────────────────────── */ ?>
<div class="agendaNavBar row">

    <?php /* Sélecteur de ressource */ ?>
    <div class="col4">
        <?php if (count($visible) > 1): ?>
            <form id="agendaResForm" method="get" action="<?= $baseUrl . $pageId ?>" style="margin:0;display:inline;">
                <input type="hidden" name="view" value="month">
                <input type="hidden" name="y" value="<?= $year ?>">
                <input type="hidden" name="m" value="<?= $month ?>">
                <select name="r" id="agendaResSelect">
                    <?php foreach ($visible as $rid => $rv): ?>
                        <option value="<?= htmlspecialchars($rid) ?>"
                            <?= ($rid === $resId ? 'selected' : '') ?>>
                            <?= htmlspecialchars(html_entity_decode(html_entity_decode((string)($rv['label'] ?? $rid), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <script>
            (function(){
                var sel = document.getElementById('agendaResSelect');
                var form = document.getElementById('agendaResForm');
                if(!sel || !form) return;

                var isEditor = <?= $isEditor ? 'true' : 'false' ?>;
                var resModes = <?= json_encode(array_map(function($rv){ return $rv['mode'] ?? booking::MODE_SLOT; }, $visible), JSON_UNESCAPED_UNICODE) ?>;

                sel.addEventListener('change', function(){
                    var rid = this.value || '';
                    var yEl = form.querySelector('input[name="y"]');
                    var mEl = form.querySelector('input[name="m"]');
                    var y = yEl ? (yEl.value || '') : '';
                    var m = mEl ? (mEl.value || '') : '';

                    // Visiteur : pas de calendrier pour slot/flex → formulaire direct
                    var md = resModes[rid] || 'slot';
                    if (!isEditor && md !== 'night') {
                        window.location.href = '<?= $baseUrl . $pageId ?>' + '/book?r=' + encodeURIComponent(rid);
                        return;
                    }

                    var qs = '?view=month&r=' + encodeURIComponent(rid) + '&y=' + encodeURIComponent(y) + '&m=' + encodeURIComponent(m);
                    window.location.href = '<?= $baseUrl . $pageId ?>' + qs;
                });
            })();
            </script>

        <?php else: ?>
            <span class="agendaResTitle"><?= htmlspecialchars($res['label'] ?? 'Agenda') ?></span>
        <?php endif; ?>
    </div>

    <?php /* Titre du mois courant */ ?>
    <div class="col4" style="text-align:center;">
        <strong class="agendaCurrentDate" id="agendaMonthTitle"></strong>
    </div>

    <?php /* Liens vers les autres vues */ ?>
    <div class="col4 agendaViewLinks">
        <?php if ($isEditor || $mode !== booking::MODE_NIGHT): ?>
            <a href="<?= $baseUrl . $pageId ?>/day?date=<?= date('Y-m-d') ?>&amp;r=<?= urlencode($resId) ?>"
               class="button agendaBtnView">Jour</a>
            <a href="<?= $baseUrl . $pageId ?>/week?date=<?= date('Y-m-d') ?>&amp;r=<?= urlencode($resId) ?>"
               class="button agendaBtnView">Semaine</a>
        <?php endif; ?>
        <?php if (!$isEditor): ?>
            <a href="<?= $baseUrl . $pageId ?>/book?r=<?= urlencode($resId) ?>"
               class="button agendaBtnBook">Réserver</a>
        <?php endif; ?>
        <?php if ($isEditor): ?>
            <a href="<?= $baseUrl . $pageId ?>/day?date=<?= date('Y-m-d') ?>&amp;r=<?= urlencode($resId) ?>"
               class="button agendaBtnToday">Aujourd'hui</a>
        <?php endif; ?>
    </div>

</div>

<?php /* ── Conteneur du calendrier — rendu par animated-calendar.js ─────── */ ?>
<div id="agendaCalWrap"></div>

<?php /* ── Formulaire d'ajout rapide (éditeurs uniquement) ──────────────── */ ?>
<?php if ($isEditor && $showMonthQuickAdd): ?>
<div class="block" style="margin-top:16px;">
    <h4>Nouvelle réservation</h4>
    <?php echo template::formOpen('agendaQuickFormIndex'); ?>
        <?php echo template::hidden('qResId', ['value' => $resId, 'before' => false]); ?>
        <div class="row">
            <div class="col6">
                <?php echo template::text('qName', [
                    'label'       => 'Nom du client',
                    'required'    => true,
                    'placeholder' => 'Prénom Nom',
                    'before'      => false,
                ]); ?>
            </div>
            <div class="col3">
                <?php echo template::date('qDate', [
                    'label'  => $mode === booking::MODE_NIGHT ? 'Arrivée' : 'Date',
                    'value'  => time(),       // timestamp entier — template::date() l'attend en int
                    'before' => false,
                ]); ?>
            </div>
            <?php if ($mode === booking::MODE_NIGHT): ?>
                <div class="col3">
                    <?php echo template::date('qEndDate', [
                        'label'  => 'Départ',
                        'before' => false,
                    ]); ?>
                </div>
            <?php elseif ($mode === booking::MODE_SLOT): ?>
                <div class="col3">
                    <?php echo template::date('qTime', [
                        'label'  => 'Heure',
                        'value'  => '',
                        'type'   => 'time',
                        'before' => false,
                    ]); ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="row">
            <div class="col12">
                <?php echo template::submit('qSubmit', ['value' => 'Enregistrer']); ?>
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
<?php echo template::formClose(); ?>
</div>
<?php endif; ?>

<?php
/*
 * Passer les données PHP à JavaScript :
 * - $events : tableau des événements du calendrier
 * - options : configuration (URL, mois, année, droits)
 */
$calConfig = json_encode([
    'baseUrl'  => $baseUrl,
    'pageId'   => $pageId,
    'resId'    => $resId,
    'isEditor' => $isEditor,
    'year'     => $year,
    'month'    => $month,
    'maxPerDay' => 3,
]);
?>
<script>
/* Lance le calendrier mensuel une fois la page chargée */
document.addEventListener('DOMContentLoaded', function () {

    var events = <?= json_encode(array_values($events), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var opts   = <?= $calConfig ?>;

    AgendaCalendar.init('agendaCalWrap', events, opts);

    // ── Titre du mois (renseigne l'élément #agendaMonthTitle) ────────────
    function refreshMonthTitle() {
        var t1 = document.getElementById('agendaMonthTitle');
        var t2 = document.getElementById('agendaCalTitle');
        if (t1 && t2) t1.textContent = t2.textContent;
    }

    // ── Synchronisation y/m dans le sélecteur ressource + URL ────────────
    var y = <?= (int)$year ?>;
    var m = <?= (int)$month ?>;

    var hidY = document.querySelector('input[name="y"]');
    var hidM = document.querySelector('input[name="m"]');

    function syncYm() {
        if (hidY) hidY.value = y;
        if (hidM) hidM.value = m;
        // Garder l'URL cohérente (sans recharger)
        try {
            var url = new URL(window.location.href);
            url.searchParams.set('view', 'month');
            url.searchParams.set('y', String(y));
            url.searchParams.set('m', String(m));
            if (!url.searchParams.get('r')) url.searchParams.set('r', opts.resId || '');
            window.history.replaceState({}, '', url.toString());
        } catch(e) {}
        refreshMonthTitle();
    }

    // Gestion prev/next : listener délégué (les boutons sont rerendus)
    document.addEventListener('click', function (ev) {
        if (!ev.target) return;
        if (ev.target.id === 'agendaCalPrev') {
            m--; if (m < 1) { m = 12; y--; }
            syncYm();
        } else if (ev.target.id === 'agendaCalNext') {
            m++; if (m > 12) { m = 1; y++; }
            syncYm();
        }
    }, true);

    syncYm();

    // ── Frontend hébergement : en mode "night", clic sur un jour → réservation
    var isEditor = <?= $isEditor ? 'true' : 'false' ?>;
    var isNight  = <?= (($mode ?? booking::MODE_SLOT) === booking::MODE_NIGHT) ? 'true' : 'false' ?>;

    if (!isEditor && isNight) {
        var wrap = document.getElementById('agendaCalWrap');
        if (wrap) {
            wrap.addEventListener('click', function (ev) {
                var day = ev.target && ev.target.closest ? ev.target.closest('.agendaCalDay') : null;
                if (!day) return;
                if (ev.target.classList && ev.target.classList.contains('agendaCalEvent')) return;

                var date = day.getAttribute('data-date');
                if (!date) return;

                ev.preventDefault();
                ev.stopPropagation();

                window.location.href = opts.baseUrl + opts.pageId +
                    '/book?r=' + encodeURIComponent(opts.resId) +
                    '&date=' + encodeURIComponent(date);
            }, true);
        }
    }

    refreshMonthTitle();
});
</script>
