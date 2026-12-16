# HR Monthly Check - Dolibarr Module

Monthly check of their HR information by the employees, so HR no longer has to chase the information every month.

## Features

- On the 15th of each month, every active employee receives a Zulip direct message asking them to check their HR information for the month before the 21st, the day the HR circle prepares the salaries. The message contains no HR information, only links to Dolibarr
- On the Dolibarr page, the employee sees the information chosen by HR in the setup, then confirms it or describes the change to make. The employee logs in with their own Dolibarr account and can change their answer at any time
- On the 21st, a message is posted to the HR Zulip stream with the number of confirmations, change requests and employees without answer, and a link to the answers page
- The answers page lists, for the chosen month, the change requests, the arrivals and departures, and the recap of all employees with their answer
- On the check page and on the answers page, a warning is shown next to a value that changed since the previous month. The values are stored when the employees are asked on the 15th, so the warning needs the values of the month before

---

## Installation

### Prerequisites

- Dolibarr >= 17.0
- PHP >= 7.4
- Leave module enabled in Dolibarr (declared as a module dependency)
- For Zulip: a bot of type "Incoming webhook" on the Zulip organization. The employees are reached on Zulip by the email of their Dolibarr user

### Module Installation

1. Copy the `hrmonthlycheck` folder into `htdocs/custom/`
2. Enable the module in **Setup > Modules > Human Resources**

---

## Setup

In **Setup > Modules > HR Monthly Check**:

- **Information to check**: the information shown on the check page and on the answers page, among the work rate, weekly hours, salary, address, unpaid leave of the month, start and end dates, IBAN and the user extrafields. Nothing is shown until it is chosen
- **Unpaid leave types**: the leave types counted as unpaid leave. Only approved leaves are counted
- **Zulip**: site URL, bot email and API key, HR stream and topic. The API key is stored encrypted
- **Test mode**: while it is on, every message (one per employee and the HR notification) is sent as a direct message to the test recipient only, so the scheduled jobs can be run by hand without reaching the employees. The employee message then links only to the check page of the test recipient, without the confirm and change links

The two scheduled jobs are disabled by default. Enable them in **Setup > Scheduled jobs** once the setup is complete:

- `HR monthly check: send the recap to employees`, on the 15th at 08:00
- `HR monthly check: notify HR`, on the 21st at 08:00

The module adds a *Work rate* field (in percent) to the user card.

An employee is a user flagged as employee, enabled, whose employment dates cover at least one day of the month.

---

## Usage

- Employees: **HRM > My monthly HR check**, or the links of the message
- HR: **HRM > Monthly HR check answers**, with the permission *See the monthly check answers of all employees*

---

## Tests

```bash
phpunit test/phpunit/
```

---

## License

GPLv3 or (at your option) any later version. See file COPYING for more information.
