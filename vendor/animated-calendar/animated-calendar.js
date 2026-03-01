/**
 * Vendor animated-calendar — Module Agenda ZwiiCMS
 * Rendu JavaScript de la vue mensuelle (calendrier de type "mois").
 *
 * Utilisation depuis la vue index.php :
 *   AgendaCalendar.init(containerId, events, options)
 *
 * events = tableau passé par PHP via json_encode(booking::$calendars)
 * Chaque event : { date, time, eventName, className, metaText, details }
 *
 * options = {
 *   baseUrl     : string  — URL racine du site
 *   pageId      : string  — slug de la page ZwiiCMS
 *   resId       : string  — ressource courante
 *   isEditor    : bool    — true si l'utilisateur est admin/éditeur
 *   year        : int     — année d'affichage initiale (YYYY)
 *   month       : int     — mois d'affichage initial (1-12)
 *   maxPerDay   : int     — nb max d'events visibles par cellule avant "+N"
 * }
 */
var AgendaCalendar = (function () {
    'use strict';

    /* ── Noms des mois et jours en français ──────────────────── */
    var MONTHS = [
        'Janvier','Février','Mars','Avril','Mai','Juin',
        'Juillet','Août','Septembre','Octobre','Novembre','Décembre'
    ];
    var DAYS = ['Lun','Mar','Mer','Jeu','Ven','Sam','Dim'];

    /* ── Variables internes ──────────────────────────────────── */
    var _container;   // élément DOM parent
    var _events;      // tableau brut des événements
    var _opts;        // options
    var _year;        // année affichée
    var _month;       // mois affiché (0-11 en interne, 1-12 en entrée)
    var _tooltip;     // élément DOM du tooltip

    /**
     * Point d'entrée public.
     * @param {string} containerId - ID du div cible
     * @param {Array}  events      - Tableau des événements (depuis PHP)
     * @param {Object} options     - Options de configuration
     */
    function init(containerId, events, options) {
        _container = document.getElementById(containerId);
        if (!_container) return;

        _events = events || [];
        _opts   = Object.assign({
            baseUrl   : '/',
            pageId    : '',
            resId     : '',
            isEditor  : false,
            year      : new Date().getFullYear(),
            month     : new Date().getMonth() + 1,
            maxPerDay : 3
        }, options);

        /* Année et mois courants (0-basé en interne) */
        _year  = _opts.year;
        _month = _opts.month - 1;  /* JS : 0 = janvier */

        /* Création du tooltip fixe */
        _tooltip = document.createElement('div');
        _tooltip.id = 'agendaCalTooltip';
        document.body.appendChild(_tooltip);

        _render();
    }

    /**
     * Construit et injecte le HTML complet du calendrier mensuel.
     * Appelé à chaque changement de mois.
     */
    function _render() {
        var html = '';

        /* ── En-tête ── */
        html += '<div id="agendaCalHeader">';
        html += '<button class="agendaCalNavBtn" id="agendaCalPrev" type="button">&#8249;</button>';
        html += '<span id="agendaCalTitle">' + MONTHS[_month] + ' ' + _year + '</span>';
        html += '<button class="agendaCalNavBtn" id="agendaCalNext" type="button">&#8250;</button>';
        html += '</div>';

        /* ── Grille ── */
        html += '<div id="agendaCalGrid">';

        /* Noms des jours */
        for (var d = 0; d < 7; d++) {
            html += '<div class="agendaCalDow">' + DAYS[d] + '</div>';
        }

        /* Calcul du 1er jour du mois et nb de jours */
        var firstDay = new Date(_year, _month, 1);
        var lastDay  = new Date(_year, _month + 1, 0);

        /* Jour de la semaine du 1er (0=dim → on ramène à lundi=0) */
        var startDow = (firstDay.getDay() + 6) % 7;

        /* Cellules vides avant le 1er */
        for (var e = 0; e < startDow; e++) {
            html += _renderDay(null);
        }

        /* Jours du mois */
        var today = new Date();
        for (var day = 1; day <= lastDay.getDate(); day++) {
            var isToday = (
                day === today.getDate() &&
                _month === today.getMonth() &&
                _year  === today.getFullYear()
            );
            var dateStr = _year + '-' +
                String(_month + 1).padStart(2, '0') + '-' +
                String(day).padStart(2, '0');
            html += _renderDay(day, dateStr, isToday);
        }

        html += '</div>'; /* #agendaCalGrid */

        /* Injection dans le DOM */
        _container.innerHTML = html;

        /* ── Événements JS ── */
        document.getElementById('agendaCalPrev').addEventListener('click', _prevMonth);
        document.getElementById('agendaCalNext').addEventListener('click', _nextMonth);

        /* Tooltip au survol des événements */
        _container.querySelectorAll('.agendaCalEvent').forEach(function (el) {
            el.addEventListener('mouseenter', _showTooltip);
            el.addEventListener('mouseleave', _hideTooltip);
            el.addEventListener('mousemove',  _moveTooltip);
        });

        /* Clic sur un jour libre en mode éditeur → vue journalière */
        if (_opts.isEditor) {
            _container.querySelectorAll('.agendaCalDay[data-date]').forEach(function (el) {
                el.addEventListener('click', function (ev) {
                    /* Ignorer si le clic vient d'un event */
                    if (ev.target.classList.contains('agendaCalEvent')) return;
                    var date = el.getAttribute('data-date');
                    if (date) {
                        window.location.href = _opts.baseUrl + _opts.pageId +
                            '/day?date=' + date + '&r=' + encodeURIComponent(_opts.resId);
                    }
                });
            });
        }
    }

    /**
     * Génère le HTML d'une cellule de jour.
     * @param {number|null} day     - Numéro du jour (null = cellule vide)
     * @param {string}      dateStr - Date YYYY-MM-DD
     * @param {boolean}     isToday - Est-ce aujourd'hui ?
     */
    function _renderDay(day, dateStr, isToday) {
        if (day === null) {
            /* Cellule vide (avant le 1er du mois) */
            return '<div class="agendaCalDay calOtherMonth"></div>';
        }

        /* Événements de ce jour */
        var dayEvents = _events.filter(function (ev) { return ev.date === dateStr; });
        var hasEvent  = dayEvents.length > 0;

        var cls = 'agendaCalDay';
        if (isToday)   cls += ' calToday';
        if (hasEvent)  cls += ' hasEvent';

        var html = '<div class="' + cls + '" data-date="' + dateStr + '">';
        html += '<span class="agendaCalDayNum">' + day + '</span>';

        /* Affichage des N premiers événements */
        var max      = _opts.maxPerDay;
        var visible  = dayEvents.slice(0, max);
        var overflow = dayEvents.length - max;

        visible.forEach(function (ev) {
            var label = ev.time ? ev.time + ' ' + _esc(ev.eventName) : _esc(ev.eventName);
            html += '<span class="agendaCalEvent ' + _esc(ev.className) + '"' +
                    ' data-meta="'    + _esc(ev.metaText)  + '"' +
                    ' data-details="' + _esc(ev.details)   + '"' +
                    ' data-name="'    + _esc(ev.eventName) + '">' +
                    label + '</span>';
        });

        if (overflow > 0) {
            html += '<span class="agendaCalMore">+' + overflow + ' autre' + (overflow > 1 ? 's' : '') + '</span>';
        }

        html += '</div>';
        return html;
    }

    /** Passe au mois précédent et re-rend le calendrier. */
    function _prevMonth() {
        _month--;
        if (_month < 0) { _month = 11; _year--; }
        _render();
    }

    /** Passe au mois suivant et re-rend le calendrier. */
    function _nextMonth() {
        _month++;
        if (_month > 11) { _month = 0; _year++; }
        _render();
    }

    /** Affiche le tooltip au survol d'un événement. */
    function _showTooltip(ev) {
        var el    = ev.currentTarget;
        var name  = el.getAttribute('data-name')    || '';
        var meta  = el.getAttribute('data-meta')    || '';
        var notes = el.getAttribute('data-details') || '';
        var html  = '<strong>' + _esc(name) + '</strong>';
        if (meta)  html += '<br>' + _esc(meta);
        if (notes) html += '<br><em>' + _esc(notes) + '</em>';
        _tooltip.innerHTML = html;
        _tooltip.classList.add('visible');
    }

    /** Masque le tooltip. */
    function _hideTooltip() {
        _tooltip.classList.remove('visible');
    }

    /** Déplace le tooltip avec la souris. */
    function _moveTooltip(ev) {
        _tooltip.style.left = (ev.clientX + 14) + 'px';
        _tooltip.style.top  = (ev.clientY + 14) + 'px';
    }

    /**
     * Échappe les caractères HTML pour éviter les XSS dans les attributs data-.
     * @param  {string} s
     * @return {string}
     */
    function _esc(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    /* ── API publique ──────────────────────────────────────────── */
    return { init: init };

}());
