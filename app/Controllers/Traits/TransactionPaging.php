<?php

namespace App\Controllers\Traits;

/**
 * Server-side pages of the transaction ledger.
 *
 * Only the requested page is read from the database. The row count comes from the
 * `transactionsummary` table (kept by triggers on `transaction`, see
 * DBBackup/Migrations/2026_11_30_transaction_summaries.sql), so no COUNT(*) runs over the ledger.
 * Until that migration is applied, the count falls back to COUNT(*) and the monthly summary is empty.
 *
 * Order is the same as before: newest created first (createddatetime DESC, id DESC).
 * Index used: transaction(accountsessionid, status, createddatetime, id).
 */
trait TransactionPaging
{
    /** Rows per page on the transaction pages. */
    protected $transactionPageSize = 10;

    /** True once the summary tables exist (checked once per request). */
    protected function summaryTablesReady(): bool
    {
        static $ready = null;

        if ($ready === null) {
            $ready = $this->db()->tableExists('transactionsummary') && $this->db()->tableExists('transactionmonthlysummary');
        }

        return $ready;
    }

    /** Active transactions on the user's active accounts (or on one of them). */
    protected function transactionCount(string $userID, string $accountID = ''): int
    {
        $bind = [$userID];
        $accountSql = '';

        if ($accountID !== '') {
            $accountSql = ' AND a.sessionid = ?';
            $bind[] = $accountID;
        }

        if ($this->summaryTablesReady()) {
            $row = $this->db()->query(
                'SELECT COALESCE(SUM(s.transactioncount), 0) AS n
                   FROM transactionsummary s
                   JOIN account a ON a.sessionid = s.accountsessionid
                  WHERE a.usersessionid = ? AND a.status = \'A\'' . $accountSql,
                $bind
            )->getRowArray();
        } else {
            $row = $this->db()->query(
                'SELECT COUNT(*) AS n
                   FROM `transaction` t
                   JOIN account a ON a.sessionid = t.accountsessionid
                  WHERE a.usersessionid = ? AND a.status = \'A\' AND t.status = \'A\'' . $accountSql,
                $bind
            )->getRowArray();
        }

        return (int) ($row['n'] ?? 0);
    }

    /**
     * One page of transactions, newest first, with what the view needs to show running balances.
     *
     * Returns: rows (same keys as activeTransactionListAccess), page, page_count, total, per_page,
     *          opening (account id => balance before this page's first row of that account).
     */
    protected function transactionPage(string $userID, string $accountID = '', int $page = 1, ?int $perPage = null): array
    {
        $perPage = max(1, $perPage ?? $this->transactionPageSize);
        $total = $this->transactionCount($userID, $accountID);
        $pageCount = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pageCount);
        $offset = ($page - 1) * $perPage;

        $result = ['rows' => [], 'page' => $page, 'page_count' => $pageCount, 'total' => $total, 'per_page' => $perPage, 'opening' => []];

        if ($total === 0) {
            return $result;
        }

        $bind = [$userID];
        $where = 'a.usersessionid = ? AND a.status = \'A\' AND t.status = \'A\'';

        if ($accountID !== '') {
            $where .= ' AND t.accountsessionid = ?';
            $bind[] = $accountID;
        }

        $order = 'ORDER BY t.createddatetime DESC, t.id DESC';

        // 1. The page's ids only (narrow, index-ordered), then the full rows for just those ids
        $ids = array_column($this->db()->query(
            'SELECT t.id FROM `transaction` t JOIN account a ON a.sessionid = t.accountsessionid
              WHERE ' . $where . ' ' . $order . ' LIMIT ' . (int) $offset . ', ' . (int) $perPage,
            $bind
        )->getResultArray(), 'id');

        if ($ids === []) {
            return $result;
        }

        $result['rows'] = $this->db()->query(
            'SELECT a.sessionid AS AccountSessionID, a.name AS AccountName, a.currentbalance AS AccountCurrentBalance,
                    t.sessionid AS TransactionSessionID, t.description AS TransactionDescription, t.date AS TransactionDate,
                    t.amount AS TransactionAmount, t.paymenttype AS TransactionPayableType,
                    t.paymentmethodsessionid AS PaymentMethodSessionID, t.balanceafter AS TransactionBalanceAfter
               FROM `transaction` t JOIN account a ON a.sessionid = t.accountsessionid
              WHERE t.id IN (' . implode(',', array_map('intval', $ids)) . ') ' . $order
        )->getResultArray();

        // 2. Balance before this page, per account on it: current balance minus every newer row's effect.
        //    Same rule as the view: an expense lowered the balance, anything else raised it.
        $newer = [];

        if ($offset > 0) {
            $rows = $this->db()->query(
                'SELECT x.accountsessionid, SUM(CASE WHEN x.paymenttype = \'expense\' THEN -x.amount ELSE x.amount END) AS effect
                   FROM (SELECT t.accountsessionid, t.paymenttype, COALESCE(t.amount, 0) AS amount
                           FROM `transaction` t JOIN account a ON a.sessionid = t.accountsessionid
                          WHERE ' . $where . ' ' . $order . ' LIMIT ' . (int) $offset . ') x
                  GROUP BY x.accountsessionid',
                $bind
            )->getResultArray();

            $newer = array_column($rows, 'effect', 'accountsessionid');
        }

        foreach ($result['rows'] as $row) {
            $id = $row['AccountSessionID'];

            if (! isset($result['opening'][$id])) {
                $result['opening'][$id] = round((float) $row['AccountCurrentBalance'] - (float) ($newer[$id] ?? 0), 2);
            }
        }

        return $result;
    }

    /**
     * Transactions per month from `transactionmonthlysummary`, newest month first.
     * Each row: month (YYYY-MM), count, income, expense, net. Empty until the migration is applied.
     */
    protected function monthlyTransactionSummary(string $userID, string $accountID = '', int $months = 12): array
    {
        if (! $this->summaryTablesReady()) {
            return [];
        }

        $bind = [$userID];
        $accountSql = '';

        if ($accountID !== '') {
            $accountSql = ' AND a.sessionid = ?';
            $bind[] = $accountID;
        }

        $rows = $this->db()->query(
            'SELECT s.month, SUM(s.transactioncount) AS count, SUM(s.totalincome) AS income, SUM(s.totalexpense) AS expense
               FROM transactionmonthlysummary s
               JOIN account a ON a.sessionid = s.accountsessionid
              WHERE a.usersessionid = ? AND a.status = \'A\'' . $accountSql . '
              GROUP BY s.month
             HAVING SUM(s.transactioncount) > 0
              ORDER BY s.month DESC
              LIMIT ' . max(1, (int) $months),
            $bind
        )->getResultArray();

        foreach ($rows as $key => $row) {
            $rows[$key]['count'] = (int) $row['count'];
            $rows[$key]['income'] = round((float) $row['income'], 2);
            $rows[$key]['expense'] = round((float) $row['expense'], 2);
            $rows[$key]['net'] = round($rows[$key]['income'] - $rows[$key]['expense'], 2);
            $rows[$key]['label'] = date('M Y', strtotime($row['month'] . '-01'));
        }

        return $rows;
    }

    /**
     * The transactionInfo array the transaction_details_module view takes, for one server page.
     * $path is the page's own URL path; the page number goes in ?page=.
     */
    protected function pagedTransactionInfo(string $userID, string $accountID, int $page, string $path, array $extra = []): array
    {
        $paged = $this->transactionPage($userID, $accountID, $page);

        return array_merge([
            'page_limit' => $paged['per_page'],
            'count' => $paged['total'],
            'page_count' => $paged['page_count'],
            'transactions' => $paged['rows'],
            'allow_all_accounts' => true,
            'server_paging' => [
                'page' => $paged['page'],
                'page_count' => $paged['page_count'],
                'total' => $paged['total'],
                'per_page' => $paged['per_page'],
                'url' => base_url($path),
            ],
            'opening_balances' => $paged['opening'],
        ], $extra);
    }
}
