<?php
/* Copyright (C) 2026 Resilio SA
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    hrmonthlycheck/lib/hrmonthlycheck.lib.php
 * \ingroup hrmonthlycheck
 * \brief   Library files with common functions for HrMonthlyCheck
 */

require_once __DIR__.'/../class/HrMonthlyCheckAnswer.class.php';

const HRMONTHLYCHECK_EMPLOYEE_CHECK_DAY = 15;
const HRMONTHLYCHECK_HR_REVIEW_DAY = 21;
const HRMONTHLYCHECK_WORKRATE_EXTRAFIELD = 'hrmonthlycheck_workrate';

/**
 * Prepare admin pages header
 *
 * @return array<int,array<int,string>>
 */
function hrmonthlycheckAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load("hrmonthlycheck@hrmonthlycheck");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/hrmonthlycheck/admin/setup.php", 1);
	$head[$h][1] = $langs->trans("Settings");
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dol_buildpath("/hrmonthlycheck/admin/about.php", 1);
	$head[$h][1] = $langs->trans("About");
	$head[$h][2] = 'about';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'hrmonthlycheck@hrmonthlycheck');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'hrmonthlycheck@hrmonthlycheck', 'remove');

	return $head;
}

/**
 * Print a table of employee recaps with their answer.
 *
 * @param HrMonthlyCheckRecap $loader Recap loader
 * @param array<int,stdClass> $recaps Recaps to show
 * @param string              $title  Title of the table
 * @return void
 */
function hrmonthlycheckPrintRecapTable($loader, $recaps, $title)
{
	global $db, $langs;

	$fields = $loader->fields($langs);

	print load_fiche_titre($title.' ('.count($recaps).')', '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th>'.$langs->trans('Employee').'</th>';
	foreach ($fields as $label) {
		print '<th>'.dol_escape_htmltag($label).'</th>';
	}
	print '<th>'.$langs->trans('HrMonthlyCheckAnswer').'</th>';
	print '</tr>';

	if (empty($recaps)) {
		print '<tr class="oddeven"><td colspan="'.(count($fields) + 2).'"><span class="opacitymedium">'.$langs->trans('None').'</span></td></tr>';
	}

	$employee = new User($db);
	foreach ($recaps as $recap) {
		$employee->id = $recap->id;
		$employee->firstname = $recap->firstname;
		$employee->lastname = $recap->lastname;
		$employee->email = $recap->email;
		$employee->status = 1;
		$employee->statut = 1;

		$values = $loader->values($recap, $langs);
		$changedFields = $loader->changedFields($recap);
		print '<tr class="oddeven">';
		print '<td class="nowraponall">'.$employee->getNomUrl(1).'</td>';
		foreach (array_keys($fields) as $key) {
			print '<td>'.dol_escape_htmltag($values[$key]).hrmonthlycheckChangedWarning($key, $changedFields, $langs).'</td>';
		}
		print '<td>'.HrMonthlyCheckAnswer::statusBadge($recap->answer_status, $langs);
		if ((string) $recap->answer_note !== '') {
			print '<br>'.dol_nl2br(dol_escape_htmltag($recap->answer_note, 0, 1));
		}
		print '</td>';
		print '</tr>';
	}

	print '</table>';
	print '</div>';
	print '<br>';
}

/**
 * Number of employees who confirmed, asked for a change or did not answer.
 *
 * @param array<int,stdClass> $recaps Recaps loaded by HrMonthlyCheckRecap::fetchAll()
 * @return array{confirmed:int,changes:int,none:int}
 */
function hrmonthlycheckCountAnswers(array $recaps): array
{
	$counts = array('confirmed' => 0, 'changes' => 0, 'none' => 0);
	foreach ($recaps as $recap) {
		if ((int) $recap->answer_status === HrMonthlyCheckAnswer::STATUS_CONFIRMED) {
			$counts['confirmed']++;
		} elseif ((int) $recap->answer_status === HrMonthlyCheckAnswer::STATUS_CHANGE_REQUESTED) {
			$counts['changes']++;
		} else {
			$counts['none']++;
		}
	}

	return $counts;
}

/**
 * Warning shown next to a field whose value changed since the previous month.
 *
 * @param string        $key           Field key
 * @param array<string> $changedFields Keys of the fields that changed
 * @param Translate     $outputlangs   Language
 * @return string HTML, empty when the field did not change
 */
function hrmonthlycheckChangedWarning(string $key, array $changedFields, $outputlangs): string
{
	if (!in_array($key, $changedFields, true)) {
		return '';
	}

	return ' '.img_warning($outputlangs->trans('HrMonthlyCheckChangedSincePreviousMonth'));
}

/**
 * Keys of the fields whose value differs from the one stored for the previous month.
 *
 * @param array<string,string> $values         Values of the month
 * @param array<string,string> $previousValues Values stored for the previous month
 * @return array<string>
 */
function hrmonthlycheckChangedFields(array $values, array $previousValues): array
{
	$changed = array();
	foreach ($values as $key => $value) {
		if (array_key_exists($key, $previousValues) && $previousValues[$key] !== $value) {
			$changed[] = $key;
		}
	}

	return $changed;
}

/**
 * Keys of the fields chosen in the setup that still exist, in the order of the available fields.
 *
 * @param string        $setting   Comma separated keys, as stored in the setup
 * @param array<string> $available Keys of the available fields
 * @return array<string>
 */
function hrmonthlycheckSelectedFields(string $setting, array $available): array
{
	return array_values(array_intersect($available, explode(',', $setting)));
}

/**
 * Whether a string is a period in the YYYYMM format.
 *
 * @param string $period Period to check
 * @return bool
 */
function hrmonthlycheckIsValidPeriod($period)
{
	return (bool) preg_match('/^\d{4}(0[1-9]|1[0-2])$/', (string) $period);
}

/**
 * Period of the month before a period.
 *
 * @param string $period Period in the YYYYMM format
 * @return string Period in the YYYYMM format
 */
function hrmonthlycheckPreviousPeriod(string $period): string
{
	$year = (int) substr($period, 0, 4);
	$month = (int) substr($period, 4, 2);

	return $month === 1 ? sprintf('%04d12', $year - 1) : sprintf('%04d%02d', $year, $month - 1);
}

/**
 * Period of the current month.
 *
 * @return string Period in the YYYYMM format
 */
function hrmonthlycheckCurrentPeriod()
{
	return dol_print_date(dol_now(), '%Y%m', 'tzserver');
}

/**
 * First and last day of a period, at midnight GMT.
 *
 * @param string $period Period in the YYYYMM format
 * @return array{0:int,1:int}
 */
function hrmonthlycheckPeriodBounds($period)
{
	$year = (int) substr($period, 0, 4);
	$month = (int) substr($period, 4, 2);
	$next = dol_get_next_month($month, $year);

	return array(
		(int) dol_mktime(0, 0, 0, $month, 1, $year, 'gmt'),
		(int) dol_mktime(0, 0, 0, $next['month'], 1, $next['year'], 'gmt') - 86400,
	);
}

/**
 * Month and year of a period, e.g. "September 2026".
 *
 * @param string    $period      Period in the YYYYMM format
 * @param Translate $outputlangs Language
 * @return string
 */
function hrmonthlycheckPeriodLabel($period, $outputlangs)
{
	$bounds = hrmonthlycheckPeriodBounds($period);

	return dol_print_date($bounds[0], '%B %Y', 'gmt', $outputlangs);
}

/**
 * Day of a period on which HR reviews the answers, at midnight GMT.
 *
 * @param string $period Period in the YYYYMM format
 * @return int
 */
function hrmonthlycheckHrReviewDate($period)
{
	return (int) dol_mktime(0, 0, 0, (int) substr($period, 4, 2), HRMONTHLYCHECK_HR_REVIEW_DAY, (int) substr($period, 0, 4), 'gmt');
}

/**
 * Work rate as shown to the employee, e.g. "90%" or "77,7%".
 *
 * @param float|string|null $workrate    Work rate in percent
 * @param Translate         $outputlangs Language
 * @return string Empty when not set
 */
function hrmonthlycheckWorkRateText($workrate, $outputlangs)
{
	if ((string) $workrate === '') {
		return '';
	}
	$number = rtrim(rtrim(number_format((float) $workrate, 2, '.', ''), '0'), '.');

	return str_replace('.', $outputlangs->transnoentitiesnoconv('SeparatorDecimal'), $number).'%';
}

/**
 * Zulip links of the employee message, with the answer links only when the employee can answer from them.
 *
 * @param string    $url         Page where the employee checks their information
 * @param bool      $withAnswers Add the confirm and change links
 * @param Translate $outputlangs Language
 * @return string Zulip Markdown
 */
function hrmonthlycheckEmployeeLinks($url, $withAnswers, $outputlangs)
{
	$links = array('['.$outputlangs->transnoentities('HrMonthlyCheckSeeMyCheck').']('.$url.')');
	if ($withAnswers) {
		$links[] = '['.$outputlangs->transnoentities('HrMonthlyCheckConfirmButton').']('.$url.'&answer=confirm)';
		$links[] = '['.$outputlangs->transnoentities('HrMonthlyCheckChangeButton').']('.$url.'&answer=change)';
	}

	return implode(' | ', $links);
}

/**
 * Restrict a leave to a period.
 *
 * @param int $start       First day of the leave (midnight GMT)
 * @param int $end         Last day of the leave (midnight GMT)
 * @param int $halfday     Dolibarr half day flag: 0 full days, -1 starts in the afternoon, 1 ends in the morning, 2 both
 * @param int $periodStart First day of the period (midnight GMT)
 * @param int $periodEnd   Last day of the period (midnight GMT)
 * @return array{start:int,end:int,halfday:int}
 */
function hrmonthlycheckClipLeave($start, $end, $halfday, $periodStart, $periodEnd)
{
	$startsInAfternoon = ($halfday == -1 || $halfday == 2) && $start >= $periodStart;
	$endsInMorning = ($halfday == 1 || $halfday == 2) && $end <= $periodEnd;

	if ($startsInAfternoon && $endsInMorning) {
		$clippedHalfday = 2;
	} elseif ($startsInAfternoon) {
		$clippedHalfday = -1;
	} elseif ($endsInMorning) {
		$clippedHalfday = 1;
	} else {
		$clippedHalfday = 0;
	}

	return array(
		'start' => max($start, $periodStart),
		'end' => min($end, $periodEnd),
		'halfday' => $clippedHalfday,
	);
}
