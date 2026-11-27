<?php

namespace App\Controllers;

/**
 * Payment plans as a whole: a list of every plan, one plan's installments and payments,
 * and cancel / reschedule for purchase, expense and income plans.
 *
 * Paid installments and the payments that settled them are never changed. Cancel and
 * reschedule only touch the unpaid remainder. Nothing here reverses a payment.
 *
 * Plan status: A active, S settled, C cancelled. Payable status: P pending, T part paid,
 * S settled, C cancelled.
 */
class PaymentPlanService extends PurchaseService
{
    /** Plan link types that can be cancelled or rescheduled here (monthly plan items and recurring rules have their own controls). */
    protected const MANAGED_LINKS = ['purchase', 'expense', 'income'];

    /** Plan link => the label shown on the list. */
    protected const LINK_TYPES = [
        'purchase' => 'Purchase',
        'expense'  => 'Expense / travel / charity',
        'income'   => 'Income',
        'planitem' => 'Monthly plan',
        'recurring' => 'Recurring rule',
    ];

    /**
     * Every plan of the user with its installment totals, newest first.
     * $filters: type (purchase|expense|income|monthly), status (active|settled|cancelled)
     */
    protected function planList(string $userID, array $filters = []): array
    {
        $rows = $this->db()->query(
            "SELECT pp.sessionid AS PaymentPlanSessionID, pp.paymentplanlink AS PaymentPlanLink,
                    pp.paymentplansessionid AS LinkSessionID, pp.description AS PaymentPlanDescription,
                    pp.status AS PaymentPlanStatus, pp.paymentplan AS PaymentPlanType,
                    COALESCE(pp.direction, IF(pp.paymentplanlink = 'income', 'IN', 'OUT')) AS PaymentPlanDirection,
                    pp.startdate AS PaymentPlanStartDate, pp.enddate AS PaymentPlanEndDate,
                    SUM(CASE WHEN p.status <> 'C' THEN 1 ELSE 0 END) AS Installments,
                    SUM(CASE WHEN p.status = 'S' THEN 1 ELSE 0 END) AS SettledInstallments,
                    COALESCE(SUM(CASE WHEN p.status <> 'C' THEN p.dueamount END), 0) AS TotalDue,
                    COALESCE(SUM(CASE WHEN p.status <> 'C' THEN p.paidamount END), 0) AS TotalPaid,
                    MIN(CASE WHEN p.status IN ('P', 'T') THEN p.duedate END) AS NextDueDate
               FROM paymentplan pp
          LEFT JOIN payable p ON p.paymentplansessionid = pp.sessionid
              WHERE pp.usersessionid = ?
           GROUP BY pp.id
           ORDER BY pp.id DESC",
            [$userID]
        )->getResultArray();

        $statusFilter = ['active' => 'A', 'settled' => 'S', 'cancelled' => 'C'][$filters['status'] ?? ''] ?? null;
        $typeFilter = ['purchase' => 'purchase', 'expense' => 'expense', 'income' => 'income', 'monthly' => 'planitem'][$filters['type'] ?? ''] ?? null;
        $today = date('Y-m-d');
        $plans = [];

        foreach ($rows as $row) {
            if (($statusFilter !== null && $row['PaymentPlanStatus'] !== $statusFilter) || ($typeFilter !== null && $row['PaymentPlanLink'] !== $typeFilter)) {
                continue;
            }

            $row['LinkLabel'] = self::LINK_TYPES[$row['PaymentPlanLink']] ?? ucfirst((string) $row['PaymentPlanLink']);
            $row['Outstanding'] = round((float) $row['TotalDue'] - (float) $row['TotalPaid'], 2);
            $row['Overdue'] = $row['PaymentPlanStatus'] === 'A' && $row['NextDueDate'] !== null && $row['NextDueDate'] < $today;
            $row['Managed'] = in_array($row['PaymentPlanLink'], self::MANAGED_LINKS, true) && $row['PaymentPlanStatus'] === 'A';
            $row['Source'] = $this->planSourceLink($row);
            $plans[] = $row;
        }

        return $plans;
    }

    /** One plan with its installments and, for each, the payments that settled it. */
    protected function planDetail(string $userID, string $planID): array
    {
        if (! $this->isSessionID($planID)) {
            return $this->paymentError('0094', 'Payment Plan', 'The payment plan was not found.');
        }

        $plan = current(array_filter($this->planList($userID), static function ($row) use ($planID) {
            return $row['PaymentPlanSessionID'] === $planID;
        })) ?: null;

        if ($plan === null) {
            return $this->paymentError('0094', 'Payment Plan', 'The payment plan was not found.');
        }

        $installments = $this->db()->table('payable')
            ->select('sessionid AS PayableSessionID, duedate AS PayableDueDate, dueamount AS PayableDueAmount, paidamount AS PayablePaidAmount, status AS PayableStatus')
            ->where('paymentplansessionid', $planID)
            ->orderBy('duedate', 'ASC')->orderBy('id', 'ASC')
            ->get()->getResultArray();

        $payments = $this->db()->table('duepaid dp')
            ->select('dp.payablesessionid, dp.settledportion, pay.sessionid AS PaymentSessionID, pay.date AS PaymentDate, a.name AS AccountName')
            ->join('payment pay', 'pay.sessionid = dp.paymentsessionid')
            ->join('account a', 'a.sessionid = pay.accountsessionid')
            ->join('payable p', 'p.sessionid = dp.payablesessionid')
            ->where('p.paymentplansessionid', $planID)
            ->where('pay.usersessionid', $userID)
            ->orderBy('pay.date', 'ASC')
            ->get()->getResultArray();

        $paidBy = [];
        foreach ($payments as $payment) {
            $paidBy[$payment['payablesessionid']][] = $payment;
        }

        foreach ($installments as $key => $installment) {
            $installments[$key]['Payments'] = $paidBy[$installment['PayableSessionID']] ?? [];
        }

        return ['success' => true, 'data' => ['Plan' => $plan, 'Installments' => $installments]];
    }

    /**
     * Where a plan came from, as a label and (when there is a page for it) a URL.
     * Expense and income plans have no backing table, so they get a label only.
     */
    protected function planSourceLink(array $plan): array
    {
        switch ($plan['PaymentPlanLink']) {
            case 'purchase':
                return ['label' => 'Purchase report', 'url' => base_url('report/transactions/purchase')];
            case 'planitem':
                return ['label' => 'Monthly plan items', 'url' => base_url('plan/items')];
            case 'income':
                return ['label' => 'Income', 'url' => null];
            case 'recurring':
                return ['label' => 'Recurring rules', 'url' => base_url('recurring/list')];
            default:
                return ['label' => $plan['PaymentPlanDescription'] ?: 'Expense', 'url' => null];
        }
    }

    /**
     * Cancel a plan's unpaid remainder. Unpaid installments become cancelled (C). A part-paid
     * installment keeps what was paid and drops the rest (dueamount = paidamount, status S).
     * The plan becomes cancelled (C). Paid amounts and payments are not changed.
     */
    protected function cancelPlan(string $userID, string $planID): array
    {
        $checked = $this->lockManagedPlan($userID, $planID);

        if (isset($checked['error_id'])) {
            return $checked;
        }

        return $this->runAtomic(function () use ($planID) {
            $db = $this->db();
            $now = time();
            $cancelled = 0;
            $trimmed = 0;
            $droppedAmount = 0.0;
            $unpaid = $this->lockedUnpaid($planID);

            if ($unpaid === []) {
                return $this->paymentError('0095', 'Payment Plan', 'There are no unpaid installments left to cancel.');
            }

            foreach ($unpaid as $payable) {
                $paid = (float) $payable['paidamount'];
                $droppedAmount += (float) $payable['dueamount'] - $paid;

                if ($paid > 0) {
                    $db->table('payable')->set(['dueamount' => $paid, 'status' => 'S', 'updateddatetime' => $now])
                        ->where('sessionid', $payable['sessionid'])->update();
                    $trimmed++;
                } else {
                    $db->table('payable')->set(['status' => 'C', 'updateddatetime' => $now])
                        ->where('sessionid', $payable['sessionid'])->update();
                    $cancelled++;
                }
            }

            $db->table('paymentplan')->set(['status' => 'C', 'updateddatetime' => $now])
                ->where('sessionid', $planID)->update();

            return ['success' => true, 'data' => [
                'PaymentPlanSessionID' => $planID,
                'CancelledInstallments' => $cancelled,
                'TrimmedInstallments' => $trimmed,
                'DroppedAmount' => round($droppedAmount, 2),
            ]];
        });
    }

    /**
     * Re-split the unpaid remainder into a new schedule. The total still owed is kept exactly:
     * untouched unpaid installments are deleted, part-paid ones are trimmed to what was paid,
     * and new installments cover the remainder. Nothing is paid by this.
     *
     * $schedule is the same shape as the purchase / expense forms: schedule_type, period, start_date.
     */
    protected function reschedulePlan(string $userID, string $planID, array $schedule): array
    {
        $checked = $this->lockManagedPlan($userID, $planID);

        if (isset($checked['error_id'])) {
            return $checked;
        }

        $normal = $this->normaliseSchedule($schedule);

        if ($normal === null || $normal['period'] < 1) {
            return $this->paymentError('0097', 'Reschedule', 'Please choose how many installments to split the remaining amount into.');
        }

        if ($normal['start_date'] < date('Y-m-d')) {
            return $this->paymentError('0098', 'Reschedule', 'The first installment of a rescheduled plan cannot be in the past.');
        }

        return $this->runAtomic(function () use ($userID, $planID, $normal) {
            $db = $this->db();
            $now = time();
            $remaining = 0.0;

            foreach ($this->lockedUnpaid($planID) as $payable) {
                $paid = (float) $payable['paidamount'];
                $remaining += (float) $payable['dueamount'] - $paid;

                if ($paid > 0) {
                    $db->table('payable')->set(['dueamount' => $paid, 'status' => 'S', 'updateddatetime' => $now])
                        ->where('sessionid', $payable['sessionid'])->update();
                } else {
                    // no payment ever touched it, so no duepaid rows reference it
                    $db->table('payable')->where('sessionid', $payable['sessionid'])->delete();
                }
            }

            $remaining = round($remaining, 2);

            if ($remaining <= 0) {
                return $this->paymentError('0095', 'Reschedule', 'Nothing is left to reschedule on this plan.');
            }

            $type = $normal['schedule_type'];
            $period = $normal['period'];
            $start = $normal['start_date'];
            $parts = $this->installmentAmounts($remaining, $period);

            for ($no = 0; $no < $period; $no++) {
                $due = $this->addPeriod($start, $type, $no);
                $created = $this->insertDatatoDB('payable', [
                    'PaymentPlanSessionID' => $planID,
                    'PayableDueDate' => $due,
                    'PayableDueDateTime' => strtotime($due),
                    'PayableDueAmount' => $parts[$no],
                    'PayablePaidAmount' => 0,
                    'PayableStatus' => 'P',
                    'PayableCreatedDateTime' => $now,
                    'PayableUpdatedDateTime' => $now,
                ]);

                if (isset($created['error_id'])) {
                    return $created;
                }
            }

            $end = $this->addPeriod($start, $type, $period - 1);
            $db->table('paymentplan')->set([
                'paymentplan' => $type,
                'period' => $period,
                'startdate' => $start,
                'startdatetime' => strtotime($start),
                'enddate' => $end,
                'enddatetime' => strtotime($end),
                'status' => 'A',
                'updateddatetime' => $now,
            ])->where('sessionid', $planID)->update();

            return ['success' => true, 'data' => [
                'PaymentPlanSessionID' => $planID,
                'Remaining' => $remaining,
                'Installments' => $period,
                'FirstDue' => $start,
                'LastDue' => $end,
            ]];
        });
    }

    /**
     * Loads the plan under a row lock and checks it can be changed here.
     * Returns the plan row, or an error array.
     */
    protected function lockManagedPlan(string $userID, string $planID)
    {
        if (! $this->isSessionID($planID)) {
            return $this->paymentError('0094', 'Payment Plan', 'The payment plan was not found.');
        }

        $plan = $this->db()->query(
            'SELECT sessionid, paymentplanlink, status FROM paymentplan WHERE sessionid = ? AND usersessionid = ? FOR UPDATE',
            [$planID, $userID]
        )->getRowArray();

        if ($plan === null) {
            return $this->paymentError('0094', 'Payment Plan', 'The payment plan was not found.');
        }

        if ($plan['status'] === 'C') {
            return $this->paymentError('0096', 'Payment Plan', 'This payment plan is already cancelled.');
        }

        if (! in_array($plan['paymentplanlink'], self::MANAGED_LINKS, true)) {
            return $this->paymentError('0095', 'Payment Plan', 'Monthly plan items and recurring rules are changed from their own pages.');
        }

        return $plan;
    }

    /** Unpaid (P or T) installments of a plan, locked for the rest of the transaction. */
    protected function lockedUnpaid(string $planID): array
    {
        return $this->db()->query(
            "SELECT sessionid, dueamount, paidamount, status FROM payable WHERE paymentplansessionid = ? AND status IN ('P', 'T') FOR UPDATE",
            [$planID]
        )->getResultArray();
    }
}
