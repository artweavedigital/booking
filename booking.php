<?php
/**
 * Agenda — module de réservation ZwiiCMS v3
 *
 * 3 modes de réservation :
 *   slot  — créneau horaire fixe (restaurant, rendez-vous)
 *   night — séjour par nuits (gîte, chambre d'hôte)
 *   flex  — période flexible (vélo, salle, location)
 *
 * Architecture : ressources configurables, zéro type hardcodé.
 */
class booking extends common
{
	const VERSION = '3.1.0';
	const UPDATE        = '0.0';
	const REALNAME      = 'Booking';
	const DELETE        = true;
	const DATADIRECTORY = '';

	const MODE_SLOT  = 'slot';
	const MODE_NIGHT = 'night';
	const MODE_FLEX  = 'flex';

	const STATUS_PENDING   = 'pending';
	const STATUS_CONFIRMED = 'confirmed';
	const STATUS_CANCELLED = 'cancelled';

	public static $actions = [
		'index'   => self::ROLE_VISITOR,
		'day'     => self::ROLE_VISITOR,
		'week'    => self::ROLE_VISITOR,
		'book'    => self::ROLE_VISITOR,
		'confirm' => self::ROLE_EDITOR,
		'cancel'  => self::ROLE_EDITOR,
		'delete'  => self::ROLE_EDITOR,
		'config'  => self::ROLE_ADMIN,
	];

	/* Données partagées avec les vues */
	public static $config    = [];
	public static $current   = [];
	public static $calendars = [];
	public static $i18nUI    = 'fr_FR';

	/* ------------------------------------------------------------------ */
	/* Bootstrap                                                            */
	/* ------------------------------------------------------------------ */

	private function boot(): void
	{
		$saved = $this->getData(['module', $this->getUrl(0), 'config']);
		self::$config = is_array($saved) ? $saved : [];
		$this->ensureDefaults();
	}

	private function ensureDefaults(): void
	{
		$c = &self::$config;
		if (empty($c['resources']) || !is_array($c['resources'])) {
			$c['resources'] = $this->defaultResources();
		}
		if (!isset($c['advanceDays']))     $c['advanceDays']     = 0;
		if (!isset($c['emailAdmin']))      $c['emailAdmin']      = '';
		if (!isset($c['defaultResource'])) $c['defaultResource'] = array_key_first($c['resources'] ?? []) ?? '';
		if (!isset($c['frontendMode']))    $c['frontendMode']    = 'agenda';
		if (!isset($c['showPageContent'])) $c['showPageContent'] = false;
		if (!isset($c['showMonthQuickAdd'])) $c['showMonthQuickAdd'] = false;
		// Normaliser les libellés (éviter les entités HTML dans les valeurs stockées)
		foreach ($c['resources'] as &$r) {
			foreach (['label','unitPrefix','guestLabel'] as $k) {
				if (isset($r[$k])) $r[$k] = $this->decodeHtmlEntities((string)$r[$k]);
			}
		}
		unset($r);

	}

	private function defaultResources(): array
	{
		return [
			'r1' => [
				'id'          => 'r1',
				'label'       => 'Ma ressource',
				'mode'        => self::MODE_SLOT,
				'enabled'     => true,
				'public'      => true,
				'units'       => 10,
				'unitPrefix'  => 'Table',
				'guestLabel'  => 'Personnes',
				'dayStart'    => '09:00',
				'dayEnd'      => '20:00',
				'duration'    => 60,
				'amStart'     => '08:00',
				'amEnd'       => '12:00',
				'pmStart'     => '13:00',
				'pmEnd'       => '18:00',
				'linked'      => '',
			],
		];
	}

	/* ------------------------------------------------------------------ */
	/* Helpers ressources                                                   */
	/* ------------------------------------------------------------------ */

	private function getResource(string $id): ?array
	{
		$r = self::$config['resources'][$id] ?? null;
		if (!$r) return null;
		// Normalisation UTF-8 (au cas où des entités HTML auraient été sauvegardées)
		foreach (['label','unitPrefix','guestLabel'] as $k) {
			if (isset($r[$k]) && is_string($r[$k])) $r[$k] = $this->decodeHtmlEntities($r[$k]);
		}
		return $r;
	}

	private function enabledResources(): array
	{
		return array_filter(self::$config['resources'] ?? [], fn($r) => !empty($r['enabled']));
	}

	private function publicResources(): array
	{
		return array_filter($this->enabledResources(), fn($r) => !empty($r['public']));
	}

	private function activeResource(bool $isEditor): string
	{
		$visible = $isEditor ? $this->enabledResources() : $this->publicResources();
		$rid = isset($_GET['r']) ? (string)$_GET['r'] : (self::$config['defaultResource'] ?? '');
		if (!$rid || !isset($visible[$rid])) {
			$rid = (string)(array_key_first($visible) ?? '');
		}
		return $rid;
	}

	
	private function resolveFrontendMode(bool $isEditor, string $resId): string
	{
		// Les éditeurs/administrateurs voient toujours toutes les vues.
		if ($isEditor) return 'agenda';

		$res  = $this->getResource($resId);
		$mode = $res['mode'] ?? self::MODE_SLOT;

		// Nuitée = hébergement : cohérence UX et éviter les vues "jour/semaine" inutiles.
		if ($mode === self::MODE_NIGHT) return 'hebergement';

		$fm = self::$config['frontendMode'] ?? 'agenda';
		return ($fm === 'hebergement') ? 'hebergement' : 'agenda';
	}

/* ------------------------------------------------------------------ */
	/* Helpers réservations                                                 */
	/* ------------------------------------------------------------------ */

	private function getBookings(): array
	{
		$raw = $this->getData(['module', $this->getUrl(0), 'bookings']);
		if (!is_array($raw)) return [];
		return $this->normalizeBookings($raw);
	}

	/**
	 * Normalise les réservations (compatibilité ascendante).
	 * Objectif :
	 *  - garantir resourceId/start/end/unit/status
	 *  - accepter d'anciens noms de champs (resId, startTs, date/time, etc.)
	 */
	private function normalizeBookings(array $raw): array
	{
		$out = [];
		foreach ($raw as $bid => $b) {
			if (!is_array($b)) continue;
			$out[(string)$bid] = $this->normalizeBooking($b, (string)$bid);
		}
		return $out;
	}

	private function normalizeBooking(array $b, string $bid): array
	{
		$out = $b;

		// ── resourceId (anciens schémas : resId, resource, rid, etc.) ───────
		if (empty($out['resourceId'])) {
			foreach (['resId', 'rid', 'resource', 'resource_id', 'res'] as $k) {
				if (!empty($out[$k])) { $out['resourceId'] = (string)$out[$k]; break; }
			}
		}

		// ── unit (anciens schémas : table, unitNo, unitId) ─────────────────
		if (!isset($out['unit']) || (int)$out['unit'] <= 0) {
			foreach (['unitNo', 'unitId', 'table'] as $k) {
				if (isset($out[$k]) && (int)$out[$k] > 0) { $out['unit'] = (int)$out[$k]; break; }
			}
			if (!isset($out['unit']) || (int)$out['unit'] <= 0) $out['unit'] = 1;
		}

		// ── status (anciens schémas : ok/valid/0/1) ────────────────────────
		$st = (string)($out['status'] ?? self::STATUS_PENDING);
		if (in_array($st, ['ok', 'valid', 'valide', 'confirmed'], true)) $st = self::STATUS_CONFIRMED;
		if (in_array($st, ['cancel', 'canceled', 'annule', 'annulé', 'cancelled'], true)) $st = self::STATUS_CANCELLED;
		if (!in_array($st, [self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_CANCELLED], true)) $st = self::STATUS_PENDING;
		$out['status'] = $st;

		// ── timestamps : start / end (secs) ─────────────────────────────────
		$start = $this->extractTs($out, ['start', 'startTs', 'tsStart', 'from', 'begin', 'dateTs']);
		$end   = $this->extractTs($out, ['end',   'endTs',   'tsEnd',   'to',   'finish']);

		// Fallback : date / time
		if (!$start) {
			$date = (string)($out['date'] ?? $out['bookDate'] ?? '');
			$time = (string)($out['time'] ?? $out['bookTime'] ?? '00:00');
			if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && preg_match('/^\d{2}:\d{2}$/', $time)) {
				$start = $this->toTs($date, $time);
			}
		}

		$out['start'] = (int)$start;

		$res  = !empty($out['resourceId']) ? $this->getResource((string)$out['resourceId']) : null;
		$mode = $res['mode'] ?? self::MODE_SLOT;

		// Si end manquant : reconstruire selon le mode
		if (!$end && $start) {
			if ($mode === self::MODE_SLOT) {
				$end = $start + max(5, (int)($res['duration'] ?? 60)) * 60;
			} elseif ($mode === self::MODE_NIGHT) {
				// anciens champs : endDate / depart
				$arr = (string)($out['arrival'] ?? $out['arrivee'] ?? $out['arrivalDate'] ?? date('Y-m-d', $start));
				$dep = (string)($out['depart']  ?? $out['departure'] ?? $out['endDate'] ?? $out['bookEndDate'] ?? '');
				if ($dep && preg_match('/^\d{4}-\d{2}-\d{2}$/', $arr) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dep)) {
					$ts = $this->resolveNight($arr, $dep);
					if ($ts) { $start = $ts['start']; $end = $ts['end']; $out['start'] = (int)$start; }
				}
				if (!$end) $end = $start + 86400; // au pire : 1 nuit
			} else { // flex
				$end = $start + 3600;
			}
		}

		$out['end'] = (int)$end;

		// ── nights (hébergement) ────────────────────────────────────────────
		if ($mode === self::MODE_NIGHT) {
			$n = (int)($out['nights'] ?? 0);
			if ($n <= 0 && $out['start'] && $out['end']) {
				$n = $this->computeNightsFromTs((int)$out['start'], (int)$out['end']);
			}
			if ($n > 0) $out['nights'] = $n;
		}

		return $out;
	}

	private function extractTs(array $b, array $keys): int
	{
		foreach ($keys as $k) {
			if (!isset($b[$k]) || $b[$k] === '') continue;
			$v = $b[$k];
			if (is_numeric($v)) {
				$t = (int)$v;
				// millisecondes → secondes
				if ($t > 200000000000) $t = (int)floor($t / 1000);
				return $t > 0 ? $t : 0;
			}
			if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) {
				$t = strtotime($v);
				return ($t && $t > 0) ? $t : 0;
			}
		}
		return 0;
	}

	private function computeNightsFromTs(int $start, int $end): int
	{
		try {
			$a = new DateTimeImmutable(date('Y-m-d', $start));
			$d = new DateTimeImmutable(date('Y-m-d', $end));
			$n = $d->diff($a)->days;
			return max(0, (int)$n);
		} catch (Exception $e) {
			return 0;
		}
	}

	private function newId(): string
	{
		try {
			return 'b' . bin2hex(random_bytes(8));
		} catch (Throwable $e) {
			return uniqid('b');
		}
	}

		
	private function bookingUnits(array $b): array
	{
	    if (isset($b['units']) && is_array($b['units']) && !empty($b['units'])) {
	        $out = [];
	        foreach ($b['units'] as $u) {
	            $u = (int)$u;
	            if ($u > 0) $out[] = $u;
	        }
	        $out = array_values(array_unique($out));
	        sort($out);
	        if (!empty($out)) return $out;
	    }
	    $u = (int)($b['unit'] ?? 0);
	    return $u > 0 ? [$u] : [];
	}
	
	private function bookingQty(array $b): int
	{
	    $q = (int)($b['qty'] ?? 0);
	    if ($q > 0) return $q;
	    $u = $this->bookingUnits($b);
	    return max(1, count($u));
	}
	
	private function pickFreeUnits(string $resId, int $start, int $end, int $qty = 1, int $preferredUnit = 0, ?string $skip = null): array
	{
	    $res = $this->getResource($resId);
	    $maxUnits = max(1, (int)($res['units'] ?? 1));
	    $qty = max(1, min($maxUnits, (int)$qty));
	
	    // Construire l’ensemble des unités occupées sur l’intervalle
	    $occupied = [];
	    foreach ($this->getBookings() as $bid => $b) {
	        if ($skip && $bid === $skip) continue;
	        if (($b['resourceId'] ?? '') !== $resId) continue;
	        if (($b['status'] ?? '') === self::STATUS_CANCELLED) continue;
	
	        $bs = (int)($b['start'] ?? 0);
	        $be = (int)($b['end']   ?? 0);
	        if (!($start < $be && $end > $bs)) continue;
	
	        foreach ($this->bookingUnits($b) as $u) $occupied[$u] = true;
	    }
	
	    if ($preferredUnit > 0) {
	        if ($preferredUnit > $maxUnits) return [];
	        if (isset($occupied[$preferredUnit])) return [];
	    }
	
	    $picked = [];
	    if ($preferredUnit > 0) $picked[] = $preferredUnit;
	
	    for ($u = 1; $u <= $maxUnits && count($picked) < $qty; $u++) {
	        if (isset($occupied[$u])) continue;
	        if (in_array($u, $picked, true)) continue;
	        $picked[] = $u;
	    }
	
	    return (count($picked) === $qty) ? $picked : [];
	}
	
	private function hasConflict(string $resId, int $unit, int $start, int $end, ?string $skip = null): bool
	{
	    if ($unit <= 0) return true;
	    return empty($this->pickFreeUnits($resId, $start, $end, 1, $unit, $skip));
	}
	
	private function toTs(string $date, string $time = '00:00'): int
	{
		$ts = strtotime($date . ' ' . $time);
		return ($ts && $ts > 0) ? $ts : 0;
	}

	/* ------------------------------------------------------------------ */
	/* Résolution timestamps selon mode                                     */
	/* ------------------------------------------------------------------ */

	private function resolveSlot(string $date, string $time, array $res): ?array
	{
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return null;
		if (!preg_match('/^\d{2}:\d{2}$/', $time)) return null;
		$start = $this->toTs($date, $time);
		if (!$start) return null;
		$end = $start + (int)($res['duration'] ?? 60) * 60;
		// Vérifier plage horaire
		$tsA = $this->toTs($date, $res['dayStart'] ?? '00:00');
		$tsB = $this->toTs($date, $res['dayEnd']   ?? '23:59') + 60;
		if ($start < $tsA || $end > $tsB) return null;
		return compact('start', 'end');
	}

	private function resolveNight(string $arrival, string $depart): ?array
	{
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $arrival)) return null;
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $depart))  return null;
		$start = $this->toTs($arrival, '14:00');
		$end   = $this->toTs($depart,  '11:00');
		if (!$start || !$end || $end <= $start) return null;
		try {
			$nights = (new DateTimeImmutable($depart))->diff(new DateTimeImmutable($arrival))->days;
		} catch (Exception $e) {
			$nights = 0;
		}
		if ($nights <= 0) return null;
		return compact('start', 'end', 'nights');
	}

	private function resolveFlex(string $date, string $period, string $time, string $endDate, string $endTime, array $res, string $halfPart = '', int $hours = 0): ?array
	{
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return null;
		switch ($period) {
			case 'fullday':
				// Journée complète : AM start → PM end (ou fallback dayStart/dayEnd)
				$start = $this->toTs($date, $res['amStart'] ?? ($res['dayStart'] ?? '08:00'));
				$end   = $this->toTs($date, $res['pmEnd']   ?? ($res['dayEnd']   ?? '18:00'));
				break;
			case 'half':
				// 1/2 journée : 5h, matin OU après-midi (choix requis)
				$halfPart = ($halfPart === 'pm') ? 'pm' : 'am';
				$start = $this->toTs($date, $halfPart === 'pm'
					? ($res['pmStart'] ?? '13:00')
					: ($res['amStart'] ?? '08:00')
				);
				$end = $start + 5 * 3600;
				// Si une fin AM/PM est définie et plus tôt, on respecte la config.
				if ($halfPart === 'am' && !empty($res['amEnd'])) {
					$cfgEnd = $this->toTs($date, (string)$res['amEnd']);
					if ($cfgEnd && $cfgEnd > $start && $cfgEnd < $end) $end = $cfgEnd;
				}
				if ($halfPart === 'pm' && !empty($res['pmEnd'])) {
					$cfgEnd = $this->toTs($date, (string)$res['pmEnd']);
					if ($cfgEnd && $cfgEnd > $start && $cfgEnd < $end) $end = $cfgEnd;
				}
				break;
			case 'hours':
				// Nombre d'heures : heure de début + durée (heures)
				if (!preg_match('/^\d{2}:\d{2}$/', $time)) return null;
				$hours = max(1, min(24, (int)$hours));
				$start = $this->toTs($date, $time);
				$end   = $start + $hours * 3600;
				break;
			case 'day':
				$start = $this->toTs($date, '00:00');
				$end   = $start + 86400;
				break;
			case 'am':
				$start = $this->toTs($date, $res['amStart'] ?? '08:00');
				$end   = $this->toTs($date, $res['amEnd']   ?? '12:00');
				break;
			case 'pm':
				$start = $this->toTs($date, $res['pmStart'] ?? '13:00');
				$end   = $this->toTs($date, $res['pmEnd']   ?? '18:00');
				break;
			case 'slot':
				if (!preg_match('/^\d{2}:\d{2}$/', $time)) return null;
				$start = $this->toTs($date, $time);
				$end   = $start + (int)($res['duration'] ?? 60) * 60;
				break;
			default: // range
				// Plage flexible :
// – si l'heure n'est pas fournie, on utilise la journée (dayStart → dayEnd).
// – si une date de fin est fournie, on l'utilise, sinon on reste sur la même date.
$startTime = preg_match('/^\d{2}:\d{2}$/', $time)
	? $time
	: (string)($res['dayStart'] ?? ($res['amStart'] ?? '08:00'));
$endTime2  = preg_match('/^\d{2}:\d{2}$/', $endTime)
	? $endTime
	: (string)($res['dayEnd'] ?? ($res['pmEnd'] ?? '18:00'));
$start = $this->toTs($date, $startTime);
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
	$end = $this->toTs($endDate, $endTime2);
} else {
	$end = $this->toTs($date, $endTime2);
}
		}
		if (!$start || !$end || $end <= $start) return null;
		return compact('start', 'end');
	}

	/* ------------------------------------------------------------------ */
	/* Ajout rapide (panel admin)                                           */
	/* ------------------------------------------------------------------ */

	private function quickAdd(): array
	{
		$resId  = (string)$this->getInput('qResId',  null);
		$name   = trim((string)$this->getInput('qName',   helper::FILTER_STRING_SHORT));
		$email  = trim((string)$this->getInput('qEmail',  helper::FILTER_MAIL));
		$phone  = trim((string)$this->getInput('qPhone',  helper::FILTER_STRING_SHORT));
		$unit   = max(1, (int)$this->getInput('qUnit',   null));
		$guests = max(1, (int)$this->getInput('qGuests', null));
		$notes  = (string)$this->getInput('qNotes',  helper::FILTER_STRING_LONG);
		$qHalf  = (string)$this->getInput('qHalfPart', null);
		$qHours = (int)$this->getInput('qHours', null);
		$qtyIn = (int)$this->getInput('qQty', null);

		$res = $this->getResource($resId);
		if (!$res)   return ['ok' => false, 'msg' => 'Ressource invalide.'];
		if (!$name)  return ['ok' => false, 'msg' => 'Nom client requis.'];
		if (!$phone) return ['ok' => false, 'msg' => 'Téléphone requis.'];
		if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'msg' => 'Email invalide.'];
		$mode = $res['mode'] ?? self::MODE_SLOT;
		$ts   = null;

		if ($mode === self::MODE_SLOT) {
			$ts = $this->resolveSlot(
				(string)$this->getInput('qDate', null),
				(string)$this->getInput('qTime', null),
				$res
			);
			if (!$ts) return ['ok' => false, 'msg' => 'Date/heure invalide ou hors plage.'];

		} elseif ($mode === self::MODE_NIGHT) {
			$ts = $this->resolveNight(
				(string)$this->getInput('qDate',    null),
				(string)$this->getInput('qEndDate', null)
			);
			if (!$ts) return ['ok' => false, 'msg' => 'Dates de séjour invalides.'];

		} else {
			$ts = $this->resolveFlex(
				(string)$this->getInput('qDate',    null),
				(string)$this->getInput('qPeriod',  null),
				(string)$this->getInput('qTime',    null),
				(string)$this->getInput('qEndDate', null),
				(string)$this->getInput('qEndTime', null),
				$res,
				$qHalf,
				$qHours
			);
			if (!$ts) return ['ok' => false, 'msg' => 'Période invalide.'];
		}


// ── Unités / quantité (flex : plusieurs unités d’un coup) ───────────
$unitsMax      = max(1, (int)($res['units'] ?? 1));
$qtyWanted     = ($mode === self::MODE_FLEX) ? max(1, (int)$qtyIn) : 1;
$qtyWanted     = min($unitsMax, $qtyWanted);
$preferredUnit = ($unit > 0 && $unit <= $unitsMax) ? $unit : 0;

$pickedUnits = $this->pickFreeUnits($resId, $ts['start'], $ts['end'], $qtyWanted, $preferredUnit);
if (empty($pickedUnits)) {
	return ['ok' => false, 'msg' => 'Conflit avec une réservation existante (indisponible).'];
}
$unit = (int)$pickedUnits[0];



// ── Option liée (quantité) — pré-vérification ──────────────────────
$linkedId    = (string)$this->getInput('qLinked', null);
$linkedQty   = max(0, (int)$this->getInput('qLinkedQty', null));
$linkedUnits = [];
if ($linkedId && $linkedQty > 0 && $this->getResource($linkedId)) {
	$linkedUnits = $this->pickFreeUnits($linkedId, $ts['start'], $ts['end'], $linkedQty, 0);
	if (empty($linkedUnits)) {
		return ['ok' => false, 'msg' => 'Option liée indisponible : pas assez d’unités libres sur cette période.'];
	}
}

		$cleaning = ($mode === self::MODE_NIGHT) && (bool)$this->getInput('qCleaning', helper::FILTER_BOOLEAN);
		$bid = $this->newId();
		$booking = [
			'resourceId' => $resId,
			'unit'       => $unit,
				'units'      => $pickedUnits,
				'qty'        => $qtyWanted,
			'start'      => $ts['start'],
			'end'        => $ts['end'],
			'nights'     => ($mode === self::MODE_NIGHT) ? (int)($ts['nights'] ?? 0) : null,
			'name'       => $name,
				'email'      => $email,
				'phone'      => $phone,
			'guests'     => $guests,
			'notes'      => $notes,
			'cleaning'   => $cleaning,
			'status'     => self::STATUS_CONFIRMED,
			'source'     => 'admin',
			'createdAt'  => time(),
		];
		$this->setData(['module', $this->getUrl(0), 'bookings', $bid, $booking]);

		
// Option liée (ex. vélos, matériel) — création ──────────────────────────
		if (!empty($linkedUnits) && $linkedId) {
			$lres = $this->getResource($linkedId);
			$lbid = $this->newId();
			$this->setData(['module', $this->getUrl(0), 'bookings', $lbid, [
				'resourceId' => $linkedId,
				'unit'       => (int)$linkedUnits[0],
				'units'      => $linkedUnits,
				'qty'        => count($linkedUnits),
				'start'      => $ts['start'],
				'end'        => $ts['end'],
				'nights'     => ($mode === self::MODE_NIGHT) ? (int)($ts['nights'] ?? 0) : null,
				'name'       => $name,
				'email'      => $email,
				'phone'      => $phone,
				'guests'     => 1,
				'notes'      => 'Lié : ' . $this->decodeHtmlEntities((string)($lres['label'] ?? '')) . ' ×' . count($linkedUnits) . ' — ' . ($res['label'] ?? ''),
				'cleaning'   => false,
				'status'     => self::STATUS_CONFIRMED,
				'source'     => 'linked',
				'linkedTo'   => $bid,
				'createdAt'  => time(),
			]]);
		}

$this->notifyAdmin($bid);
		return ['ok' => true, 'msg' => 'Réservation enregistrée.'];
	}

	/* ------------------------------------------------------------------ */
	/* Events calendarGC (vue mensuelle)                                   */
	/* ------------------------------------------------------------------ */

	private function buildCalendarEvents(array $bookings, string $resId, bool $isEditor): array
	{
		$events = [];
		$res    = $this->getResource($resId);
		if (!$res) return [];
		$mode   = $res['mode'] ?? self::MODE_SLOT;

		foreach ($bookings as $bid => $b) {
			if (($b['resourceId'] ?? '') !== $resId) continue;
			$status = $b['status'] ?? self::STATUS_PENDING;
			$bName  = $this->decodeHtmlEntities((string)($b['name'] ?? ''));
			$bNotes = $this->decodeHtmlEntities((string)($b['notes'] ?? ''));
			if (!$isEditor && $status === self::STATUS_CANCELLED) continue;
			$start = (int)($b['start'] ?? 0);
			$end   = (int)($b['end']   ?? 0);
			if (!$start) continue;

			if ($mode === self::MODE_NIGHT) {
				$day  = strtotime(date('Y-m-d', $start));
				$last = strtotime(date('Y-m-d', $end));
				// Meta (éditeur) : unité + nuits + ménage
				$__n = $isEditor ? (int)($b['nights'] ?? 0) : 0;
				if ($isEditor && $__n <= 0 && $end) $__n = $this->computeNightsFromTs($start, $end);
				$__meta = ($res['unitPrefix'] ?? 'U') . ' ' . ($b['unit'] ?? '');
				if ($__n > 0) $__meta .= ' · ' . $__n . ' nuit' . ($__n > 1 ? 's' : '');
				if (!empty($b['cleaning'])) $__meta .= ' — ménage';
				while ($day < $last) {
					$events[] = [
						'date'      => date('Y-m-d', $day),
						'time'      => '',
						'eventName' => $isEditor ? $bName : (($mode === self::MODE_NIGHT) ? 'Occupé' : 'Réservé'),
						'className' => 'booking' . ucfirst($status),
						'metaText'  => $isEditor ? $__meta : '',
						'details'   => $isEditor ? $bNotes : '',
					];
					$day += 86400;
				}
			} else {
				$events[] = [
					'date'      => date('Y-m-d', $start),
					'time'      => ($mode === self::MODE_SLOT) ? date('H:i', $start) : '',
					'eventName' => $isEditor ? $bName : (($mode === self::MODE_NIGHT) ? 'Occupé' : 'Réservé'),
					'className' => 'booking' . ucfirst($status),
					'metaText'  => $isEditor ? (($res['unitPrefix'] ?? 'U') . (($this->bookingQty($b) > 1) ? (' ×' . $this->bookingQty($b)) : (' ' . ($b['unit'] ?? ''))) . ' · ' . ($b['guests'] ?? 1) . ' ' . ($res['guestLabel'] ?? 'pers.')) : '',
					'details'   => $isEditor ? $bNotes : '',
				];
			}
		}
		return $events;
	}

	/* ------------------------------------------------------------------ */
	/* Grille journalière (partagée day + week)                            */
	/* ------------------------------------------------------------------ */

	private function buildDayGrid(string $resId, int $dayTs, bool $isEditor): array
	{
		$res  = $this->getResource($resId);
		if (!$res) return ['slots' => [], 'cells' => [], 'units' => 1];
		$mode  = $res['mode'] ?? self::MODE_SLOT;
		$units = max(1, (int)($res['units'] ?? 1));
		$date  = date('Y-m-d', $dayTs);
		$dStart = $this->toTs($date, '00:00');
		$dEnd   = $dStart + 86400;


		// Plage et pas selon le mode
		if ($mode === self::MODE_NIGHT) {
			$step   = 1440; // 1 jour complet = 1 ligne
			$tsFrom = $this->toTs($date, '00:00');
			$tsTo   = $tsFrom + 86400;
		} elseif ($mode === self::MODE_SLOT) {
			// Vue Jour : pas de 30 minutes, de 06:00 à 24:00 (minuit)
			$step   = 30;
			$tsFrom = $this->toTs($date, '06:00');
			$tsTo   = $this->toTs($date, '24:00');
		} else { // flex
			$step   = 30;
			$tsFrom = $this->toTs($date, $res['amStart'] ?? '08:00');
			$tsTo   = $this->toTs($date, $res['pmEnd']   ?? '18:00');
		}

		$slots = [];
		for ($t = $tsFrom; $t < $tsTo; $t += $step * 60) {
			$slots[] = $t;
		}

		// Réservations du jour pour cette ressource
		$bookings = [];
		foreach ($this->getBookings() as $bid => $b) {
			if (($b['resourceId'] ?? '') !== $resId) continue;
			if (!$isEditor && ($b['status'] ?? '') === self::STATUS_CANCELLED) continue;
			$bs = (int)($b['start'] ?? 0);
			$be = (int)($b['end']   ?? 0);
			// Inclure si le booking touche cette journée
			$dStart = $this->toTs($date, '00:00');
			$dEnd   = $dStart + 86400;
			if ($bs < $dEnd && $be > $dStart) {
				$bookings[$bid] = $b;
			}
		}

		// Cellules [slotIndex][unitNo]
		$cells = [];
		foreach ($slots as $si => $slotTs) {
			$cells[$si] = [];
			for ($u = 1; $u <= $units; $u++) {
				$cell = ['class' => 'slotFree', 'label' => '', 'booking' => null, 'isStart' => false];
				foreach ($bookings as $bid => $b) {
					if (!in_array($u, $this->bookingUnits($b), true)) continue;
					$bs = (int)($b['start'] ?? 0);
					$be = (int)($b['end']   ?? 0);
					if (($mode === self::MODE_NIGHT) ? ($bs < $dEnd && $be > $dStart) : ($slotTs >= $bs && $slotTs < $be)) {
						$status = $b['status'] ?? self::STATUS_CONFIRMED;
						if ($status === self::STATUS_CANCELLED) {
							$cell['class'] = 'slotCancelled';
						} elseif ($status === self::STATUS_PENDING) {
							$cell['class'] = 'slotPending';
						} else {
							$cell['class'] = 'slotConfirmed';
						}
						$cell['booking'] = array_merge($b, ['id' => $bid]);
						$cell['isStart'] = ($mode === self::MODE_NIGHT)
							? (date('Y-m-d', $bs) === $date)
							: ($slotTs === $bs);
						if ($cell['isStart']) {
							$lbl = $isEditor ? ($this->decodeHtmlEntities((string)($b['name'] ?? ''))) : (($mode === self::MODE_NIGHT) ? 'Occupé' : 'Réservé');
							$q   = $isEditor ? $this->bookingQty($b) : 1;
							if ($isEditor && $q > 1) $lbl .= ' ×' . $q;
							$cell['label'] = $lbl;
						}
						break;
					}
				}
				$cells[$si][$u] = $cell;
			}
		}

		return ['slots' => $slots, 'cells' => $cells, 'units' => $units];
	}

	/* ------------------------------------------------------------------ */
	/* Action : vue mensuelle (index)                                       */
	/* ------------------------------------------------------------------ */

	public function index()
	{
		$this->boot();
		$isEditor = ($this->getUser('role') >= self::ROLE_EDITOR);
		$visible  = $isEditor ? $this->enabledResources() : $this->publicResources();
		$resId    = $this->activeResource($isEditor);

		// ── Frontend : mode d’affichage (agenda / hébergement) ───────────────
		// Pour les visiteurs :
		//   • Hébergement : mois uniquement (arrivée / départ)
		//   • Agenda      : jour par défaut, semaine puis mois
		if (!$isEditor) {
			$res  = $this->getResource($resId);
			$mode = $res['mode'] ?? self::MODE_SLOT;
			// Visiteur : calendrier réservé à l'hébergement (gîte / chambre)
			if ($mode !== self::MODE_NIGHT) {
				$this->addOutput([
					'redirect' => helper::baseUrl() . $this->getUrl(0) . '/book?r=' . urlencode($resId),
				]);
				return;
			}
		}

		if ($isEditor && $this->isPost()) {
			$res = $this->quickAdd();
			$this->addOutput([
				'redirect'     => helper::baseUrl() . $this->getUrl(0) . '?r=' . urlencode($resId),
				'notification' => $res['msg'],
				'state'        => $res['ok'],
			]);
			return;
		}

		$bookings        = $this->getBookings();
		self::$calendars = $this->buildCalendarEvents($bookings, $resId, $isEditor);
		self::$current   = [
			'resId'   => $resId,
			'visible' => $visible,
			'res'     => $this->getResource($resId),
		];

		$this->addOutput([
			'showBarEditButton' => true,
			'showPageContent'   => !empty(self::$config['showPageContent']),
			'view'              => 'index',
			'vendor'            => ['animated-calendar'],
		]);
	}

	/* ------------------------------------------------------------------ */
	/* Action : vue journalière                                             */
	/* ------------------------------------------------------------------ */

	public function day()
	{
		$this->boot();
		$isEditor = ($this->getUser('role') >= self::ROLE_EDITOR);
		$visible  = $isEditor ? $this->enabledResources() : $this->publicResources();
		if (empty($visible)) { $this->addOutput(['access' => false]); return; }

		$resId = $this->activeResource($isEditor);
		$date  = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'])
			? (string)$_GET['date'] : date('Y-m-d');
		$dayTs = strtotime($date . ' 00:00');


		if (!$isEditor) {
			$res  = $this->getResource($resId);
			$mode = $res['mode'] ?? self::MODE_SLOT;
			// Visiteur : pas de calendrier pour resto / rendez-vous
			if ($mode !== self::MODE_NIGHT) {
				$this->addOutput([
					'redirect' => helper::baseUrl() . $this->getUrl(0) . '/book?r=' . urlencode($resId),
				]);
				return;
			}
			// Hébergement : mois uniquement
			$ts = strtotime($date);
			$this->addOutput([
				'redirect' => helper::baseUrl() . $this->getUrl(0) . '?view=month&y=' . date('Y', $ts) . '&m=' . date('n', $ts) . '&r=' . urlencode($resId),
			]);
			return;
		}


		if ($isEditor && $this->isPost()) {
			$res = $this->quickAdd();
			$this->addOutput([
				'redirect'     => helper::baseUrl() . $this->getUrl(0) . '/day?date=' . $date . '&r=' . urlencode($resId),
				'notification' => $res['msg'],
				'state'        => $res['ok'],
			]);
			return;
		}

		$grid = $this->buildDayGrid($resId, $dayTs, $isEditor);
		self::$current = array_merge($grid, [
			'resId'   => $resId,
			'date'    => $date,
			'dayTs'   => $dayTs,
			'visible' => $visible,
			'res'     => $this->getResource($resId),
		]);

		$this->addOutput([
			'showBarEditButton' => true,
			'showPageContent'   => !empty(self::$config['showPageContent']),
			'view'              => 'day',
		]);
	}

	/* ------------------------------------------------------------------ */
	/* Action : vue semaine                                                 */
	/* ------------------------------------------------------------------ */

	public function week()
	{
		$this->boot();
		$isEditor = ($this->getUser('role') >= self::ROLE_EDITOR);
		$visible  = $isEditor ? $this->enabledResources() : $this->publicResources();
		if (empty($visible)) { $this->addOutput(['access' => false]); return; }

		$resId = $this->activeResource($isEditor);
		$date  = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'])
			? (string)$_GET['date'] : date('Y-m-d');

		// Normaliser au lundi
		$dow      = (int)date('N', strtotime($date));
		$mondayTs = strtotime($date) - ($dow - 1) * 86400;
		$monday   = date('Y-m-d', $mondayTs);


		if (!$isEditor) {
			$res  = $this->getResource($resId);
			$mode = $res['mode'] ?? self::MODE_SLOT;
			if ($mode !== self::MODE_NIGHT) {
				$this->addOutput([
					'redirect' => helper::baseUrl() . $this->getUrl(0) . '/book?r=' . urlencode($resId),
				]);
				return;
			}
			$ts = strtotime($monday);
			$this->addOutput([
				'redirect' => helper::baseUrl() . $this->getUrl(0) . '?view=month&y=' . date('Y', $ts) . '&m=' . date('n', $ts) . '&r=' . urlencode($resId),
			]);
			return;
		}


		if ($isEditor && $this->isPost()) {
			$res = $this->quickAdd();
			$this->addOutput([
				'redirect'     => helper::baseUrl() . $this->getUrl(0) . '/week?date=' . $monday . '&r=' . urlencode($resId),
				'notification' => $res['msg'],
				'state'        => $res['ok'],
			]);
			return;
		}

		$days = [];
		for ($i = 0; $i < 7; $i++) {
			$dayTs  = $mondayTs + $i * 86400;
			$grid   = $this->buildDayGrid($resId, $dayTs, $isEditor);
			$days[] = array_merge($grid, [
				'date' => date('Y-m-d', $dayTs),
				'ts'   => $dayTs,
			]);
		}

		self::$current = [
			'resId'   => $resId,
			'monday'  => $monday,
			'monday_ts' => $mondayTs,
			'visible' => $visible,
			'res'     => $this->getResource($resId),
			'days'    => $days,
		];

		$this->addOutput([
			'showBarEditButton' => true,
			'showPageContent'   => !empty(self::$config['showPageContent']),
			'view'              => 'week',
		]);
	}

	/* ------------------------------------------------------------------ */
	/* Action : formulaire public de réservation                           */
	/* ------------------------------------------------------------------ */

	public function book()
	{
		$this->boot();
		$visible = $this->publicResources();
		if (empty($visible)) { $this->addOutput(['access' => false]); return; }

		if ($this->isPost()) {
			$resId  = (string)$this->getInput('bookResId',  null);
			$name   = trim((string)$this->getInput('bookName',   helper::FILTER_STRING_SHORT));
			$email  = trim((string)$this->getInput('bookEmail',  helper::FILTER_MAIL));
			$phone  = trim((string)$this->getInput('bookPhone',  helper::FILTER_STRING_SHORT));
			$unitIn = (int)$this->getInput('bookUnit',   null);
			$guests = max(1, (int)$this->getInput('bookGuests', null));
			$notes  = (string)$this->getInput('bookNotes',  helper::FILTER_STRING_LONG);
			$halfP  = (string)$this->getInput('bookHalfPart', null);
			$hours  = (int)$this->getInput('bookHours', null);

			$res = $this->getResource($resId);
			if (!$res || empty($visible[$resId])) {
				$this->addOutput(['notification' => 'Ressource invalide.', 'state' => false]); return;
			}
			if (!$name || !$phone) {
				$this->addOutput(['notification' => 'Nom et téléphone requis.', 'state' => false]); return;
			}
			if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
				$this->addOutput(['notification' => 'Adresse email invalide.', 'state' => false]); return;
			}

			$mode = $res['mode'] ?? self::MODE_SLOT;
			$ts   = null;
			if ($mode === self::MODE_SLOT) {
				$ts = $this->resolveSlot(
					(string)$this->getInput('bookDate', null),
					(string)$this->getInput('bookTime', null),
					$res
				);
			} elseif ($mode === self::MODE_NIGHT) {
				$ts = $this->resolveNight(
					(string)$this->getInput('bookDate',    null),
					(string)$this->getInput('bookEndDate', null)
				);
			} else {
				$ts = $this->resolveFlex(
					(string)$this->getInput('bookDate',    null),
					(string)$this->getInput('bookPeriod',  null),
					(string)$this->getInput('bookTime',    null),
					(string)$this->getInput('bookEndDate', null),
					(string)$this->getInput('bookEndTime', null),
					$res,
					$halfP,
					$hours
				);
			}

			if (!$ts) {
				$this->addOutput(['notification' => 'Date ou période invalide.', 'state' => false]); return;
			}

			$advance = (int)(self::$config['advanceDays'] ?? 0);
			if ($advance > 0 && $ts['start'] < time() + $advance * 86400) {
				$this->addOutput([
					'notification' => 'Réservation trop proche — merci de réserver au moins ' . $advance . ' jour(s) à l\'avance.',
					'state'        => false,
				]);
				return;
			}


			
// ── Unités / quantité ───────────────────────────────────────────────
			$unitsMax      = max(1, (int)($res['units'] ?? 1));
			$preferredUnit = ($unitIn > 0 && $unitIn <= $unitsMax) ? $unitIn : 0;

			$qtyWanted = ($mode === self::MODE_FLEX)
				? max(1, (int)$this->getInput('bookQty', null))
				: 1;
			$qtyWanted = min($unitsMax, $qtyWanted);

			$pickedUnits = $this->pickFreeUnits($resId, $ts['start'], $ts['end'], $qtyWanted, $preferredUnit);
			if (empty($pickedUnits)) {
				$this->addOutput([
					'notification' => ($preferredUnit > 0)
						? 'Ce créneau n’est plus disponible.'
						: 'Aucune disponibilité sur cette période.',
					'state'        => false,
				]);
				return;
			}
			$unit = (int)$pickedUnits[0];

			// ── Option liée (quantité) — pré-vérification ───────────────────
			$linkedResId = trim((string)$this->getInput('bookLinkedResId', null));
			$linkedQty   = max(0, (int)$this->getInput('bookLinkedQty', null));
			$linkedUnits = [];
			if ($linkedResId && $linkedQty > 0 && $this->getResource($linkedResId)) {
				$linkedUnits = $this->pickFreeUnits($linkedResId, $ts['start'], $ts['end'], $linkedQty, 0);
				if (empty($linkedUnits)) {
					$this->addOutput([
						'notification' => 'Option indisponible : il ne reste pas assez d’unités sur cette période.',
						'state'        => false,
					]);
					return;
				}
			}

// ── Nombre de nuits (hébergement) ───────────────────────────────
			$nights = ($mode === self::MODE_NIGHT) ? (int)($ts['nights'] ?? 0) : 0;

			$bid = $this->newId();
			$this->setData(['module', $this->getUrl(0), 'bookings', $bid, [
				'resourceId' => $resId,
				'unit'       => $unit,
				'units'      => $pickedUnits,
				'qty'        => $qtyWanted,
				'start'      => $ts['start'],
				'end'        => $ts['end'],
				'nights'     => ($mode === self::MODE_NIGHT) ? (int)($ts['nights'] ?? 0) : null,
				'name'       => $name,
				'email'      => $email,
				'phone'      => $phone,
				'guests'     => $guests,
				'notes'      => $notes,
				'cleaning'   => ($mode === self::MODE_NIGHT) && (bool)$this->getInput('bookCleaning', helper::FILTER_BOOLEAN),
				'status'     => self::STATUS_PENDING,
				'source'     => 'public',
				'createdAt'  => time(),
			]]);

			
// ── Option liée (ex. vélos, matériel) ──────────────────────────────────
			if (!empty($linkedUnits) && $linkedResId) {
				$lres = $this->getResource($linkedResId);
				$lbid = $this->newId();
				$this->setData(['module', $this->getUrl(0), 'bookings', $lbid, [
					'resourceId' => $linkedResId,
					'unit'       => (int)$linkedUnits[0],
					'units'      => $linkedUnits,
					'qty'        => count($linkedUnits),
					'start'      => $ts['start'],
					'end'        => $ts['end'],
					'nights'     => ($mode === self::MODE_NIGHT) ? $nights : null,
					'name'       => $name,
					'email'      => $email,
					'phone'      => $phone,
					'guests'     => 1,
					'notes'      => 'Option ' . $this->decodeHtmlEntities((string)($lres['label'] ?? '')) . ' ×' . count($linkedUnits) . ' — liée à ' . $bid,
					'cleaning'   => false,
					'status'     => self::STATUS_PENDING,
					'source'     => 'public-linked',
					'linkedTo'   => $bid,
					'createdAt'  => time(),
				]]);
			}

$this->notifyAdmin($bid);
			$this->addOutput([
				'redirect'     => helper::baseUrl() . $this->getUrl(0),
				'notification' => 'Votre demande a été envoyée. Nous vous contacterons rapidement.',
				'state'        => true,
			]);
			return;
		}

		$preResId = isset($_GET['r'])    && isset($visible[$_GET['r']]) ? (string)$_GET['r'] : array_key_first($visible);
		$preDate  = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? (string)$_GET['date'] : '';
		$preTime  = isset($_GET['time']) && preg_match('/^\d{2}:\d{2}$/', $_GET['time'])        ? (string)$_GET['time'] : '';
		$preUnit  = (isset($_GET['unit']) && ctype_digit($_GET['unit'])) ? (int)$_GET['unit'] : 0;

		
$selRes = $this->getResource($preResId);
$linkedResId = (string)($selRes['linked'] ?? '');
$linkedResObj = null;
if ($linkedResId) {
	$lr = $this->getResource($linkedResId);
	if (is_array($lr) && !empty($lr['enabled'])) $linkedResObj = $lr;
}

self::$current = [
			'visible'  => $visible,
			'preResId' => $preResId,
			'preDate'  => $preDate,
			'preTime'  => $preTime,
			'preUnit'  => $preUnit,
			'linkedResId'  => $linkedResId,
			'linkedResObj' => $linkedResObj,
		];

		$this->addOutput([
			'showPageContent' => !empty(self::$config['showPageContent']),
			'view'            => 'book',
		]);
	}

	/* ------------------------------------------------------------------ */
	/* Actions admin : confirm / cancel / delete                            */
	/* ------------------------------------------------------------------ */

	public function confirm()
	{
		$this->boot();
		if (!$this->isPost()) {
			$this->addOutput([
				'redirect'     => helper::baseUrl() . $this->getUrl(0),
				'notification' => 'Action invalide.',
				'state'        => false,
			]);
			return;
		}
		$bid = $this->getUrl(2);
		$b   = $this->getData(['module', $this->getUrl(0), 'bookings', $bid]);
		if ($b) {
			$b['status'] = self::STATUS_CONFIRMED;
			$this->setData(['module', $this->getUrl(0), 'bookings', $bid, $b]);
		}
		$this->addOutput([
			'redirect'     => helper::baseUrl() . $this->getUrl(0),
			'notification' => 'Réservation confirmée.',
			'state'        => true,
		]);
	}

	public function cancel()
	{
		$this->boot();
		if (!$this->isPost()) {
			$this->addOutput([
				'redirect'     => helper::baseUrl() . $this->getUrl(0),
				'notification' => 'Action invalide.',
				'state'        => false,
			]);
			return;
		}
		$bid = $this->getUrl(2);
		$b   = $this->getData(['module', $this->getUrl(0), 'bookings', $bid]);
		if ($b) {
			$b['status'] = self::STATUS_CANCELLED;
			$this->setData(['module', $this->getUrl(0), 'bookings', $bid, $b]);
		}
		$this->addOutput([
			'redirect'     => helper::baseUrl() . $this->getUrl(0),
			'notification' => 'Réservation annulée.',
			'state'        => true,
		]);
	}

	public function delete()
	{
		$this->boot();
		if (!$this->isPost()) {
			$this->addOutput([
				'redirect'     => helper::baseUrl() . $this->getUrl(0),
				'notification' => 'Action invalide.',
				'state'        => false,
			]);
			return;
		}
		$bid = $this->getUrl(2);
		$this->deleteData(['module', $this->getUrl(0), 'bookings', $bid]);
		$this->addOutput([
			'redirect'     => helper::baseUrl() . $this->getUrl(0),
			'notification' => 'Réservation supprimée.',
			'state'        => true,
		]);
	}

	/* ------------------------------------------------------------------ */
	/* Configuration                                                        */
	/* ------------------------------------------------------------------ */

	public function config()
	{
		$this->boot();

		if ($this->isPost()) {
			$c = self::$config;
			$c['advanceDays']     = max(0, (int)$this->getInput('cfgAdvanceDays', null));
			$c['emailAdmin']      = (string)$this->getInput('cfgEmailAdmin', helper::FILTER_MAIL);
			$c['defaultResource'] = (string)$this->getInput('cfgDefaultResource', null);
			$fm = (string)$this->getInput('cfgFrontendMode', null);
			if (!in_array($fm, ['agenda','hebergement'], true)) $fm = 'agenda';
			$c['frontendMode'] = $fm;


			
			$c['showPageContent']   = (bool)$this->getInput('cfgShowPageContent', helper::FILTER_BOOLEAN);
			$c['showMonthQuickAdd'] = (bool)$this->getInput('cfgShowMonthQuickAdd', helper::FILTER_BOOLEAN);
// Mise à jour des ressources existantes
			$postedRes = $this->getInput('res', null);
			if (is_array($postedRes)) {
				foreach ($postedRes as $rid => $rdata) {
					if (!isset($c['resources'][$rid]) || !is_array($rdata)) continue;
					$mode = in_array($rdata['mode'] ?? '', [self::MODE_SLOT, self::MODE_NIGHT, self::MODE_FLEX], true)
						? $rdata['mode'] : $c['resources'][$rid]['mode'];
					$c['resources'][$rid] = array_merge($c['resources'][$rid], [
						'label'      => mb_substr(strip_tags($this->decodeHtmlEntities((string)($rdata['label'] ?? ''))), 0, 60),
						'mode'       => $mode,
						'enabled'    => !empty($rdata['enabled']),
						'public'     => !empty($rdata['public']),
						'units'      => max(1, (int)($rdata['units'] ?? 1)),
						'unitPrefix' => mb_substr(strip_tags($this->decodeHtmlEntities((string)($rdata['unitPrefix'] ?? ''))), 0, 20),
						'guestLabel' => mb_substr(strip_tags($this->decodeHtmlEntities((string)($rdata['guestLabel'] ?? ''))), 0, 30),
						'duration'   => max(5, (int)($rdata['duration'] ?? 60)),
						'dayStart'   => $this->sanitizeTime((string)($rdata['dayStart'] ?? '08:00')),
						'dayEnd'     => $this->sanitizeTime((string)($rdata['dayEnd']   ?? '20:00')),
						'amStart'    => $this->sanitizeTime((string)($rdata['amStart']  ?? '08:00')),
						'amEnd'      => $this->sanitizeTime((string)($rdata['amEnd']    ?? '12:00')),
						'pmStart'    => $this->sanitizeTime((string)($rdata['pmStart']  ?? '13:00')),
						'pmEnd'      => $this->sanitizeTime((string)($rdata['pmEnd']    ?? '18:00')),
						'linked'     => substr(trim((string)($rdata['linked'] ?? '')), 0, 20),
					]);
				}
			}

			// Supprimer une ressource
			$delId = (string)$this->getInput('deleteRes', null);
			if ($delId && isset($c['resources'][$delId])) {
				unset($c['resources'][$delId]);
			}

			// Ajouter une nouvelle ressource
			$newLabel = trim((string)$this->getInput('newResLabel', null));
			$newLabel = mb_substr(strip_tags($this->decodeHtmlEntities($newLabel)), 0, 60);
			$newMode  = (string)$this->getInput('newResMode', null);
			if (!in_array($newMode, [self::MODE_SLOT, self::MODE_NIGHT, self::MODE_FLEX], true)) $newMode = self::MODE_SLOT;
			if ($newLabel) {
				$nid = 'r' . substr(md5($newLabel . time()), 0, 6);
				$c['resources'][$nid] = array_merge($this->defaultResources()['r1'], [
					'id'    => $nid,
					'label' => $newLabel,
					'mode'  => $newMode,
				]);
			}

			$this->setData(['module', $this->getUrl(0), 'config', $c]);

			$this->addOutput([
				'redirect'     => helper::baseUrl() . $this->getUrl(0) . '/config',
				'notification' => 'Configuration enregistrée.',
				'state'        => true,
			]);
			return;
		}

		// Tableau des réservations pour l'admin (avec id injecté dans chaque entrée)
		$rawBookings = $this->getBookings();
		$bookings = [];
		foreach ($rawBookings as $bid => $b) {
			$bookings[] = array_merge($b, ['id' => $bid]);
		}
		usort($bookings, fn($a, $b) => ($b['createdAt'] ?? 0) - ($a['createdAt'] ?? 0));
		self::$current = ['bookings' => $bookings];

		$this->addOutput([
			'showBarEditButton' => true,
			'title'             => 'Configuration Agenda',
			'view'              => 'config',
		]);
	}

	/* ------------------------------------------------------------------ */
	/* Utilitaires                                                          */
	/* ------------------------------------------------------------------ */

	private function sanitizeTime(string $t): string
	{
		return preg_match('/^\d{2}:\d{2}$/', $t) ? $t : '00:00';
	}

	private function decodeHtmlEntities(string $s): string
	{
		// Convertit d'éventuelles entités (ex: V&amp;eacute;los) en UTF-8 lisible.
		// Certains contenus peuvent être doublement encodés (&amp;eacute;). On décode donc en boucle (max 3 passes).
		$s = (string)$s;
		for ($i = 0; $i < 3; $i++) {
			$d = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			if ($d === $s) break;
			$s = $d;
		}
		// Retire les contrôles invisibles
		$s = preg_replace('/[\x00-\x1F\x7F]/u', '', $s);
		return trim($s);
	}

	private function notifyAdmin(string $bid): void
	{
		$email = self::$config['emailAdmin'] ?? '';
		if (!$email) return;
		$b   = $this->getData(['module', $this->getUrl(0), 'bookings', $bid]);
		$res = $b ? $this->getResource($b['resourceId'] ?? '') : null;
		if (!$b || !$res) return;
		$subject = 'Réservation — ' . ($res['label'] ?? '');
		$body    = '<h3>' . htmlspecialchars($b['name'] ?? '') . '</h3>';
		$body   .= '<p>Du <strong>' . date('d/m/Y H:i', $b['start']) . '</strong>';
		$body   .= ' au <strong>' . date('d/m/Y H:i', $b['end']) . '</strong></p>';
		if (!empty($b['phone'])) $body .= '<p>Tél. : ' . htmlspecialchars($b['phone']) . '</p>';
		if (!empty($b['notes'])) $body .= '<p>' . nl2br(htmlspecialchars($b['notes'])) . '</p>';
		$this->sendMail($email, $subject, $body, $b['email'] ?? '');
	}
}