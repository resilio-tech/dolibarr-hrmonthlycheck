<?php
/* Copyright (C) 2026 Resilio SA
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file       class/HrMonthlyCheckRecap.class.php
 * \ingroup    hrmonthlycheck
 * \brief      HR information of the employees for a month.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT.'/holiday/class/holiday.class.php';
require_once __DIR__.'/../lib/hrmonthlycheck.lib.php';

/**
 * Class HrMonthlyCheckRecap
 */
class HrMonthlyCheckRecap
{
	/** Translation keys of the fields that are not user extrafields, in display order */
	const NATIVE_FIELDS = array(
		'workrate' => 'HrMonthlyCheckWorkRate',
		'weeklyhours' => 'WeeklyHours',
		'salary' => 'Salary',
		'address' => 'Address',
		'unpaidleave' => 'HrMonthlyCheckUnpaidLeave',
		'datestart' => 'HrMonthlyCheckStartDate',
		'dateend' => 'HrMonthlyCheckEndDate',
		'iban' => 'IBAN',
	);

	const EXTRAFIELD_PREFIX = 'options_';

	/** @var DoliDB Database connection */
	public $db;

	/** @var string Last error message */
	public $error = '';

	/** @var ExtraFields User extrafields */
	private $extrafields;

	/** @var array<string,string> Labels of the user extrafields that can be checked, keyed by code */
	private $extraFieldLabels = array();

	/** @var array<string> Keys of the fields chosen in the setup */
	private $selectedFields;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database connection
	 */
	public function __construct($db)
	{
		$this->db = $db;

		$this->extrafields = new ExtraFields($db);
		foreach ($this->extrafields->fetch_name_optionals_label('user') as $code => $label) {
			if ($code !== HRMONTHLYCHECK_WORKRATE_EXTRAFIELD && $this->extrafields->attributes['user']['type'][$code] !== 'separate') {
				$this->extraFieldLabels[$code] = $label;
			}
		}

		$this->selectedFields = hrmonthlycheckSelectedFields(getDolGlobalString('HRMONTHLYCHECK_FIELDS'), array_keys($this->availableFields()));
	}

	/**
	 * Load the recap of the employees working during a period.
	 *
	 * @param string $period Period in the YYYYMM format
	 * @param int    $userId Restrict to one employee (0 = all)
	 * @return array<int,stdClass>|null Keyed by user id, null on error
	 */
	public function fetchAll(string $period, int $userId = 0): ?array
	{
		global $conf;

		list($periodStart, $periodEnd) = hrmonthlycheckPeriodBounds($period);
		$firstDay = dol_print_date($periodStart, '%Y-%m-%d', 'gmt');
		$lastDay = dol_print_date($periodEnd, '%Y-%m-%d', 'gmt');

		$sql = "SELECT u.rowid, u.firstname, u.lastname, u.email, u.salary, u.weeklyhours, u.dateemployment, u.dateemploymentend,";
		$sql .= " u.address, u.zip, u.town, d.nom as state, d.code_departement as state_code, c.code as country_code, c.label as country,";
		$sql .= " a.status as answer_status, a.note as answer_note, a.date_answer, pv.fieldvalues as previous_values, ue.".HRMONTHLYCHECK_WORKRATE_EXTRAFIELD." as workrate";
		foreach ($this->selectedFields as $key) {
			if (strpos($key, self::EXTRAFIELD_PREFIX) === 0) {
				$sql .= ", ue.".substr($key, strlen(self::EXTRAFIELD_PREFIX))." as ".$key;
			}
		}
		$sql .= " FROM ".$this->db->prefix()."user as u";
		$sql .= " LEFT JOIN ".$this->db->prefix()."c_departements as d ON d.rowid = u.fk_state";
		$sql .= " LEFT JOIN ".$this->db->prefix()."c_country as c ON c.rowid = u.fk_country";
		$sql .= " LEFT JOIN ".$this->db->prefix()."user_extrafields as ue ON ue.fk_object = u.rowid";
		$sql .= " LEFT JOIN ".$this->db->prefix()."hrmonthlycheck_answer as a ON a.fk_user = u.rowid";
		$sql .= " AND a.entity = ".((int) $conf->entity)." AND a.yearmonth = '".$this->db->escape($period)."'";
		$sql .= " LEFT JOIN ".$this->db->prefix()."hrmonthlycheck_value as pv ON pv.fk_user = u.rowid";
		$sql .= " AND pv.entity = ".((int) $conf->entity)." AND pv.yearmonth = '".$this->db->escape(hrmonthlycheckPreviousPeriod($period))."'";
		$sql .= " WHERE u.entity IN (".getEntity('user').")";
		$sql .= " AND u.employee = 1 AND u.statut = 1";
		$sql .= " AND (u.dateemployment IS NULL OR u.dateemployment <= '".$this->db->escape($lastDay)."')";
		$sql .= " AND (u.dateemploymentend IS NULL OR u.dateemploymentend >= '".$this->db->escape($firstDay)."')";
		if ($userId > 0) {
			$sql .= " AND u.rowid = ".((int) $userId);
		}
		$sql .= " ORDER BY u.lastname, u.firstname, u.rowid";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return null;
		}

		$recaps = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$obj->id = (int) $obj->rowid;
			$obj->datestart = $this->db->jdate($obj->dateemployment, 1);
			$obj->dateend = $this->db->jdate($obj->dateemploymentend, 1);
			$obj->starts_in_period = $obj->datestart && $obj->datestart >= $periodStart && $obj->datestart <= $periodEnd;
			$obj->ends_in_period = $obj->dateend && $obj->dateend >= $periodStart && $obj->dateend <= $periodEnd;
			$obj->date_answer = $this->db->jdate($obj->date_answer);
			$obj->previous_values = json_decode((string) $obj->previous_values, true) ?: array();
			$obj->leaves = array();
			$obj->ibans = array();
			$recaps[$obj->id] = $obj;
		}
		$this->db->free($resql);

		if (!$this->loadUnpaidLeaves($recaps, $firstDay, $lastDay, $periodStart, $periodEnd) || !$this->loadIbans($recaps)) {
			return null;
		}

		return $recaps;
	}

	/**
	 * Store the values of the employees for a period, to compare them with the next month.
	 *
	 * @param string              $period Period in the YYYYMM format
	 * @param array<int,stdClass> $recaps Recaps loaded by fetchAll() for this period
	 * @return bool False on error
	 */
	public function storeValues(string $period, array $recaps): bool
	{
		global $conf;

		if (empty($recaps)) {
			return true;
		}

		$this->db->begin();

		$sql = "DELETE FROM ".$this->db->prefix()."hrmonthlycheck_value";
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " AND yearmonth = '".$this->db->escape($period)."'";
		$sql .= " AND fk_user IN (".$this->db->sanitize(implode(',', array_keys($recaps))).")";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return false;
		}

		foreach ($recaps as $recap) {
			$sql = "INSERT INTO ".$this->db->prefix()."hrmonthlycheck_value (entity, fk_user, yearmonth, fieldvalues)";
			$sql .= " VALUES (".((int) $conf->entity).", ".((int) $recap->id).", '".$this->db->escape($period)."'";
			$sql .= ", '".$this->db->escape((string) json_encode($this->rawValues($recap)))."')";
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				$this->db->rollback();
				return false;
			}
		}

		$this->db->commit();

		return true;
	}

	/**
	 * Keys of the fields chosen in the setup whose value changed since the values stored for the previous month.
	 *
	 * @param stdClass $recap Recap loaded by fetchAll()
	 * @return array<string>
	 */
	public function changedFields(stdClass $recap): array
	{
		return hrmonthlycheckChangedFields($this->rawValues($recap), $recap->previous_values);
	}

	/**
	 * Values of the fields chosen in the setup for one employee, independent of the language.
	 *
	 * @param stdClass $recap Recap loaded by fetchAll()
	 * @return array<string,string>
	 */
	private function rawValues(stdClass $recap): array
	{
		$values = array();
		foreach ($this->selectedFields as $key) {
			switch ($key) {
				case 'address':
					$values[$key] = implode("\n", array($recap->address, $recap->zip, $recap->town, $recap->state_code, $recap->country_code));
					break;
				case 'unpaidleave':
					$values[$key] = (string) json_encode($recap->leaves);
					break;
				case 'iban':
					$values[$key] = implode(',', $recap->ibans);
					break;
				default:
					$values[$key] = (string) $recap->$key;
			}
		}

		return $values;
	}

	/**
	 * Add to each recap the approved unpaid leaves overlapping the period.
	 *
	 * @param array<int,stdClass> $recaps      Recaps keyed by user id
	 * @param string              $firstDay    First day of the period (YYYY-MM-DD)
	 * @param string              $lastDay     Last day of the period (YYYY-MM-DD)
	 * @param int                 $periodStart First day of the period (midnight GMT)
	 * @param int                 $periodEnd   Last day of the period (midnight GMT)
	 * @return bool False on error
	 */
	private function loadUnpaidLeaves(array $recaps, string $firstDay, string $lastDay, int $periodStart, int $periodEnd): bool
	{
		$typeIds = array_filter(array_map('intval', explode(',', getDolGlobalString('HRMONTHLYCHECK_UNPAID_LEAVE_TYPES'))));
		if (empty($typeIds) || empty($recaps)) {
			return true;
		}

		$sql = "SELECT h.fk_user, h.date_debut, h.date_fin, h.halfday";
		$sql .= " FROM ".$this->db->prefix()."holiday as h";
		$sql .= " WHERE h.entity IN (".getEntity('holiday').")";
		$sql .= " AND h.statut = ".((int) Holiday::STATUS_APPROVED);
		$sql .= " AND h.fk_type IN (".$this->db->sanitize(implode(',', $typeIds)).")";
		$sql .= " AND h.fk_user IN (".$this->db->sanitize(implode(',', array_keys($recaps))).")";
		$sql .= " AND h.date_debut <= '".$this->db->escape($lastDay)."'";
		$sql .= " AND h.date_fin >= '".$this->db->escape($firstDay)."'";
		$sql .= " ORDER BY h.date_debut";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return false;
		}

		while ($obj = $this->db->fetch_object($resql)) {
			$leave = hrmonthlycheckClipLeave(
				(int) $this->db->jdate($obj->date_debut, 1),
				(int) $this->db->jdate($obj->date_fin, 1),
				(int) $obj->halfday,
				$periodStart,
				$periodEnd
			);
			$leave['days'] = num_open_day($leave['start'], $leave['end'], 0, 1, $leave['halfday'], '', (int) $obj->fk_user);
			$recaps[(int) $obj->fk_user]->leaves[] = $leave;
		}
		$this->db->free($resql);

		return true;
	}

	/**
	 * Add to each recap the IBANs of all its bank accounts.
	 *
	 * @param array<int,stdClass> $recaps Recaps keyed by user id
	 * @return bool False on error
	 */
	private function loadIbans(array $recaps): bool
	{
		if (empty($recaps)) {
			return true;
		}

		$sql = "SELECT rib.fk_user, rib.iban_prefix as iban";
		$sql .= " FROM ".$this->db->prefix()."user_rib as rib";
		$sql .= " WHERE rib.fk_user IN (".$this->db->sanitize(implode(',', array_keys($recaps))).")";
		$sql .= " ORDER BY rib.rowid";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return false;
		}

		while ($obj = $this->db->fetch_object($resql)) {
			$iban = dolDecrypt((string) $obj->iban);
			if ($iban !== '') {
				$recaps[(int) $obj->fk_user]->ibans[] = $iban;
			}
		}
		$this->db->free($resql);

		return true;
	}

	/**
	 * Translation keys of all the fields that can be chosen in the setup, in display order.
	 *
	 * @return array<string,string>
	 */
	public function availableFields(): array
	{
		$fields = self::NATIVE_FIELDS;
		foreach ($this->extraFieldLabels as $code => $label) {
			$fields[self::EXTRAFIELD_PREFIX.$code] = $label;
		}

		return $fields;
	}

	/**
	 * Labels of the fields chosen in the setup, in display order.
	 *
	 * @param Translate $outputlangs Language
	 * @return array<string,string>
	 */
	public function fields($outputlangs): array
	{
		$outputlangs->loadLangs(array('users', 'salaries', 'companies', 'bills'));

		$available = $this->availableFields();
		$fields = array();
		foreach ($this->selectedFields as $key) {
			$fields[$key] = $outputlangs->transnoentities($available[$key]);
		}

		return $fields;
	}

	/**
	 * Values of the fields chosen in the setup for one employee, as plain text.
	 *
	 * @param stdClass  $recap       Recap loaded by fetchAll()
	 * @param Translate $outputlangs Language
	 * @return array<string,string>
	 */
	public function values(stdClass $recap, $outputlangs): array
	{
		$values = array();
		foreach ($this->selectedFields as $key) {
			$values[$key] = dol_string_nohtmltag($this->value($key, $recap, $outputlangs));
		}

		return $values;
	}

	/**
	 * Value of one field for one employee.
	 *
	 * @param string    $key         Field key
	 * @param stdClass  $recap       Recap loaded by fetchAll()
	 * @param Translate $outputlangs Language
	 * @return string
	 */
	private function value(string $key, stdClass $recap, $outputlangs): string
	{
		global $conf;

		switch ($key) {
			case 'workrate':
				return hrmonthlycheckWorkRateText($recap->workrate, $outputlangs);
			case 'weeklyhours':
				return ((string) $recap->weeklyhours !== '') ? price($recap->weeklyhours, 0, $outputlangs, 0, 0) : '';
			case 'salary':
				return ((string) $recap->salary !== '') ? price($recap->salary, 0, $outputlangs, 1, -1, -1, $conf->currency) : '';
			case 'address':
				return dol_format_address($recap, 1, ', ', $outputlangs);
			case 'unpaidleave':
				return $this->leavesText($recap->leaves, $outputlangs);
			case 'datestart':
				return $recap->datestart ? dol_print_date($recap->datestart, 'day', 'gmt', $outputlangs) : '';
			case 'dateend':
				return $recap->dateend ? dol_print_date($recap->dateend, 'day', 'gmt', $outputlangs) : '';
			case 'iban':
				return implode(', ', $recap->ibans);
			default:
				return $this->extraFieldText(substr($key, strlen(self::EXTRAFIELD_PREFIX)), $recap->$key, $outputlangs);
		}
	}

	/**
	 * Recap of one employee as label and value by field key, as shown to the employee.
	 *
	 * @param stdClass  $recap       Recap loaded by fetchAll()
	 * @param Translate $outputlangs Language
	 * @return array<string,array{label:string,value:string}>
	 */
	public function lines(stdClass $recap, $outputlangs): array
	{
		$values = $this->values($recap, $outputlangs);

		$lines = array();
		foreach ($this->fields($outputlangs) as $key => $label) {
			$lines[$key] = array('label' => $label, 'value' => $values[$key] !== '' ? $values[$key] : '-');
		}

		return $lines;
	}

	/**
	 * Plain text value of a user extrafield.
	 *
	 * @param string    $code        Extrafield code
	 * @param mixed     $value       Raw value
	 * @param Translate $outputlangs Language
	 * @return string
	 */
	private function extraFieldText(string $code, $value, $outputlangs): string
	{
		if ($this->extrafields->attributes['user']['type'][$code] == 'boolean') {
			return yn($value ? 1 : 0, 1, 0);
		}

		return (string) $this->extrafields->showOutputField($code, $value, '', 'user', $outputlangs);
	}

	/**
	 * Unpaid leaves of the period, e.g. "03/09/2026 - 05/09/2026 (3)".
	 *
	 * @param array<int,array{start:int,end:int,halfday:int,days:float}> $leaves      Leaves
	 * @param Translate                                                   $outputlangs Language
	 * @return string
	 */
	private function leavesText(array $leaves, $outputlangs): string
	{
		if (empty($leaves)) {
			return $outputlangs->transnoentities('None');
		}

		$texts = array();
		foreach ($leaves as $leave) {
			$texts[] = dol_print_date($leave['start'], 'day', 'gmt', $outputlangs).' - '.dol_print_date($leave['end'], 'day', 'gmt', $outputlangs)
				.' ('.$outputlangs->transnoentities('HrMonthlyCheckNbDays', price($leave['days'], 0, $outputlangs, 0, 0)).')';
		}

		return implode(', ', $texts);
	}
}
