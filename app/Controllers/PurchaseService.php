<?php

namespace App\Controllers;

use DateTime;

class PurchaseService extends PaymentService
{
    public function __construct() {
        helper('text'); // Load the text helper containing random_string()
    }

    /**
     * Units an item can be bought in (Shopping cart). 'whole' units take whole numbers only.
     * Keys are stored in item.unittype and shopitem.unittype.
     */
    protected $cartUnitTypes = [
        'pcs'    => ['label' => 'Pieces',     'whole' => true],
        'kg'     => ['label' => 'Kilograms',  'whole' => false],
        'g'      => ['label' => 'Grams',      'whole' => false],
        'l'      => ['label' => 'Litres',     'whole' => false],
        'ml'     => ['label' => 'Millilitres','whole' => false],
        'm'      => ['label' => 'Metres',     'whole' => false],
        'pack'   => ['label' => 'Packs',      'whole' => true],
        'box'    => ['label' => 'Boxes',      'whole' => true],
        'bottle' => ['label' => 'Bottles',    'whole' => true],
        'dozen'  => ['label' => 'Dozens',     'whole' => false],
    ];

    /** null until checked: whether the 2026_12_14_shopping_cart migration has run. */
    private $cartSchemaReady = null;

    /**
     * Creates the purchase (+ items). When items are given their total must match
     * the purchase amount; this is checked before anything is written.
     *
     * $commonDiscount (optional, Shopping cart): ['type' => 'percent'|'amount', 'value' => ...],
     * one discount for the whole cart. It is shared across the items in proportion to their
     * price after their own discounts (spreadDiscount), so every item row still adds up:
     * original - discount = final.
     */
    protected function purchaseInitProcess($userID, $description, $shopID, $amount, $itemList, $commonDiscount = null)
    {
        if(!$this->isSessionID($shopID)){
            return $this->paymentError('0042', 'Purchase', 'Please select a valid shop.');
        }

        $amount = $this->toAmount($amount);
        $items = [];
        $TotalAmt = 0;
        $discountAmt = 0;
        $finalAmt = 0;
        $withUnitType = $this->cartReady();

        if(is_array($itemList) && count($itemList) > 0){
            $lines = [];

            foreach ($itemList as $item) {
                $units = $this->toQuantity($item['units'] ?? null);
                $unitPrice = $this->toAmount($item['unit_price'] ?? null);
                $discount = $this->toAmount($item['discount'] ?? 0) ?? 0;
                $name = trim((string) ($item['name'] ?? ''));
                $unitType = strtolower(trim((string) ($item['unit_type'] ?? '')));

                if($name === '' || $units === null || $units <= 0 || $unitPrice === null || $unitPrice < 0 || $discount < 0 || $discount > round($units * $unitPrice, 2)){
                    return $this->paymentError('0043', 'Purchase Items', 'Please check the item list: every item needs a name, units, unit price and a valid discount.');
                }

                if($unitType !== '' && !isset($this->cartUnitTypes[$unitType])){
                    return $this->paymentError('0101', 'Purchase Items', 'The unit of "'.$name.'" is not one of the units the cart offers. Pick it again from the list.');
                }

                if($unitType !== '' && $this->cartUnitTypes[$unitType]['whole'] && floor($units) != $units){
                    return $this->paymentError('0102', 'Purchase Items', '"'.$name.'" is counted in '.strtolower($this->cartUnitTypes[$unitType]['label']).', so its quantity must be a whole number.');
                }

                $original = round($units * $unitPrice, 2);
                $lines[] = [
                    'name' => $name,
                    'units' => $units,
                    'unit_price' => $unitPrice,
                    'unit_type' => $unitType,
                    'original' => $original,
                    'discount' => $discount,
                    'final' => round($original - $discount, 2),
                ];
            }

            $common = $this->commonDiscountAmount($commonDiscount, round(array_sum(array_column($lines, 'final')), 2));

            if(is_array($common)){
                return $common;
            }

            $shares = $this->spreadDiscount($common, array_column($lines, 'final'));

            foreach ($lines as $index => $line) {
                $lineDiscount = round($line['discount'] + $shares[$index], 2);
                $lineFinal = round($line['original'] - $lineDiscount, 2);

                $TotalAmt += $line['original'];
                $discountAmt += $lineDiscount;
                $finalAmt += $lineFinal;

                $unitText = ($line['unit_type'] !== '') ? ' '.$line['unit_type'] : '';
                $row = [
                    'ItemName' => mb_substr($line['name'], 0, 50),
                    'ItemDescription' => mb_substr('('.$line['name'].' * '.(float) $line['units'].$unitText.')', 0, 50),
                    'ItemOriginalPrice' => $line['original'],
                    'ItemlDiscountAmount' => $lineDiscount,
                    'ItemFinalPrice' => $lineFinal,
                    'ItemUnits' => $line['units'],
                    'ItemUnitPrice' => $line['unit_price']
                ];

                if($withUnitType && $line['unit_type'] !== ''){
                    $row['ItemUnitType'] = $line['unit_type'];
                }

                $items[] = $row;
            }

            if(abs(round($finalAmt, 2) - $amount) >= 0.01){
                return $this->paymentError('0026', 'Purchase Items', 'The item total ('.number_format($finalAmt, 2).') does not match the purchase amount ('.number_format($amount, 2).').');
            }
        }elseif($this->commonDiscountAmount($commonDiscount, 0) !== 0.0){
            return $this->paymentError('0103', 'Common Discount', 'A common discount is shared across items. Add the items, or remove the discount.');
        }else{
            $TotalAmt = $amount;
            $finalAmt = $amount;
        }

        $now = time();
        $newPurchase = $this->insertDatatoDB('purchase', [
            'ShopSessionID' => $shopID,
            'PurchaseDescription' => mb_substr((string) $description, 0, 50),
            'PurchaseDate' => date('Y-m-d'),
            'UserSessionID' => $userID,
            'PurchaseDateTime' => $now,
            'PurchaseTotalAmount' => round($TotalAmt, 2),
            'PurchaseTotalDiscount' => round($discountAmt, 2),
            'PurchaseFinalAmount' => round($finalAmt, 2),
            'PurchaseCreatedDateTime' => $now,
            'PurchaseUpdatedDateTime' => $now,
        ]);

        if(isset($newPurchase['error_id'])){
            return $newPurchase;
        }

        $purchaseInfo = $this->getDatafromDB(
                        ['purchase'],
                        ['PurchaseID' => $newPurchase['id']],
                        ['PurchaseSessionID']
                    );

        if(isset($purchaseInfo['error_id'])){
            return $purchaseInfo;
        }

        foreach ($items as $item) {
            $newItem = $this->insertDatatoDB('item', ['PurchaseSessionID' => $purchaseInfo['PurchaseSessionID']] + $item);

            if(isset($newItem['error_id'])){
                return $newItem;
            }
        }

        // The cart lists these items for this shop next time, with the price just paid
        if($withUnitType && isset($lines)){
            $this->rememberShopItems($userID, $shopID, $lines);
        }

        // Most used shops first in the purchase form
        $db = \Config\Database::connect();
        $updated = $db->table('shopaccessorder')
            ->set('accesscount', 'accesscount + 1', false)
            ->where(['shopsessionid' => $shopID, 'usersessionid' => $userID])
            ->update();

        if($db->affectedRows() < 1){
            $newShopAccess = $this->insertDatatoDB('shopaccessorder', [
                'ShopSessionID' => $shopID,
                'UserSessionID' => $userID,
                'ShopAccessOrderAccessCount' => 1
            ]);

            if(isset($newShopAccess['error_id'])){
                return $newShopAccess;
            }
        }

        return ['success' => true, 'data' => $purchaseInfo];
    }

    // ------------------------------------------------------------------
    // Shopping cart: common discount, saved shop items
    // ------------------------------------------------------------------

    /**
     * An item quantity: up to 3 decimals (0.125 kg), unlike money (toAmount, 2 decimals).
     * cart.js rounds quantities the same way. null when it is not a number.
     */
    protected function toQuantity($value)
    {
        if (is_string($value)) {
            $value = str_replace(',', '', trim($value));
        }

        if (! is_numeric($value) || ! is_finite((float) $value)) {
            return null;
        }

        return round((float) $value, 3);
    }

    /** Whether the shopping cart migration (item.unittype, shopitem) has run. */
    protected function cartReady(): bool
    {
        if($this->cartSchemaReady === null){
            $db = \Config\Database::connect();
            $this->cartSchemaReady = $db->tableExists('shopitem') && $db->fieldExists('unittype', 'item');
        }

        return $this->cartSchemaReady;
    }

    /**
     * The cart's common discount in money, worked out on $base (the items after their own
     * discounts). 0.0 when there is none, or an error array.
     */
    protected function commonDiscountAmount($input, float $base)
    {
        if(!is_array($input)){
            return 0.0;
        }

        $value = $this->toAmount($input['value'] ?? 0);

        if($value === null || $value < 0){
            return $this->paymentError('0103', 'Common Discount', 'The common discount must be a number of zero or more.');
        }

        if($value == 0){
            return 0.0;
        }

        if(($input['type'] ?? '') === 'percent'){
            if($value > 100){
                return $this->paymentError('0103', 'Common Discount', 'A percentage discount cannot be more than 100%.');
            }

            return round($base * $value / 100, 2);
        }

        if($value > $base){
            return $this->paymentError('0103', 'Common Discount', 'The common discount ('.number_format($value, 2).') is more than the items cost after their own discounts ('.number_format($base, 2).').');
        }

        return round($value, 2);
    }

    /**
     * Shares $total across lines in proportion to $finals (each line's price after its own
     * discount). A line never gets more than its own price. The cents lost to rounding go to
     * the largest lines first, so the shares add up to $total exactly.
     * public/assets/js/purchase/cart.js (spreadDiscount) does the same, so the cart shows
     * what is saved.
     */
    protected function spreadDiscount(float $total, array $finals): array
    {
        $finals = array_values($finals);
        $shares = array_fill(0, count($finals), 0.0);
        $sum = array_sum($finals);

        if($total <= 0 || $sum <= 0){
            return $shares;
        }

        $given = 0.0;

        foreach ($finals as $index => $final) {
            $shares[$index] = min(round($total * $final / $sum, 2), $final);
            $given += $shares[$index];
        }

        $left = round($total - $given, 2);
        $order = array_keys($finals);
        usort($order, function ($a, $b) use ($finals) {
            return ($finals[$b] <=> $finals[$a]) ?: ($a <=> $b);
        });

        foreach ($order as $index) {
            if(abs($left) < 0.005){
                break;
            }

            $room = ($left > 0) ? round($finals[$index] - $shares[$index], 2) : $shares[$index];
            $move = min(abs($left), $room);
            $step = ($left > 0) ? $move : -$move;
            $shares[$index] = round($shares[$index] + $step, 2);
            $left = round($left - $step, 2);
        }

        return $shares;
    }

    /** Shops for the cart: the ones the user buys from most first, then every other shop. */
    protected function shopOptions(string $userID): array
    {
        $this->limit = 0;
        $shops = $this->rowsOf($this->userShopList($userID));
        $shops = array_merge($shops, $this->rowsOf($this->otherShopList(array_column($shops, 'ShopSessionID'))));

        return array_values(array_filter($shops, function ($shop) {
            return isset($shop['ShopSessionID']) && $this->isSessionID($shop['ShopSessionID']);
        }));
    }

    /** The user's saved items, most bought first. */
    protected function shopItemList(string $userID): array
    {
        if(!$this->cartReady()){
            return [];
        }

        return \Config\Database::connect()->table('shopitem si')
            ->select('si.sessionid AS id, si.shopsessionid AS shop, sh.name AS shopname, si.name, si.unittype AS unit,
                      si.lastunitprice AS price, si.usecount AS uses', false)
            ->join('shop sh', 'sh.sessionid = si.shopsessionid', 'left')
            ->where('si.usersessionid', $userID)
            ->where('si.status', 'A')
            ->orderBy('si.usecount', 'DESC')
            ->orderBy('si.name', 'ASC')
            ->limit(1000)
            ->get()->getResultArray();
    }

    /**
     * Adds or updates a saved item (one per user, shop and name). A removed item with the
     * same name comes back. Returns the saved row or an error array.
     */
    protected function shopItemSave(string $userID, array $input)
    {
        if(!$this->cartReady()){
            return $this->paymentError('0104', 'Shopping Cart', 'The shopping cart needs the 2026_12_14_shopping_cart migration. Run it, then reload the page.');
        }

        $shopID = (string) ($input['shop'] ?? '');
        $name = trim((string) ($input['name'] ?? ''));
        $unitType = strtolower(trim((string) ($input['unit'] ?? '')));
        $price = $this->toAmount($input['price'] ?? 0);
        $itemID = (string) ($input['id'] ?? '');

        if(!$this->isSessionID($shopID) || $this->rowsOf($this->getDatafromDB(['shop'], ['ShopSessionID' => $shopID], ['ShopSessionID'])) === []){
            return $this->paymentError('0042', 'Purchase', 'Please select a valid shop.');
        }

        if($name === '' || mb_strlen($name) > 50){
            return $this->paymentError('0105', 'Shop Item', 'An item needs a name of up to 50 characters.');
        }

        if(!isset($this->cartUnitTypes[$unitType])){
            return $this->paymentError('0101', 'Shop Item', 'Pick a unit for the item from the list.');
        }

        if($price === null || $price < 0){
            return $this->paymentError('0105', 'Shop Item', 'The unit price must be zero or more.');
        }

        $db = \Config\Database::connect();
        $now = time();

        if($itemID !== ''){
            if(!$this->isSessionID($itemID)){
                return $this->paymentError('0106', 'Shop Item', 'That saved item was not found. Reload the page and try again.');
            }

            $clash = $db->table('shopitem')->where(['usersessionid' => $userID, 'shopsessionid' => $shopID, 'name' => $name])
                ->where('sessionid !=', $itemID)->countAllResults();

            if($clash > 0){
                return $this->paymentError('0105', 'Shop Item', '"'.$name.'" is already saved for this shop.');
            }

            $db->table('shopitem')
                ->where(['sessionid' => $itemID, 'usersessionid' => $userID])
                ->update(['shopsessionid' => $shopID, 'name' => $name, 'unittype' => $unitType, 'lastunitprice' => $price, 'status' => 'A', 'updateddatetime' => $now]);

            if($db->affectedRows() < 1 && $db->table('shopitem')->where(['sessionid' => $itemID, 'usersessionid' => $userID])->countAllResults() === 0){
                return $this->paymentError('0106', 'Shop Item', 'That saved item was not found. Reload the page and try again.');
            }
        }else{
            $db->query(
                'INSERT INTO `shopitem` (usersessionid, shopsessionid, name, unittype, lastunitprice, usecount, status, createddatetime, updateddatetime)
                 VALUES (?, ?, ?, ?, ?, 0, \'A\', ?, ?)
                 ON DUPLICATE KEY UPDATE unittype = VALUES(unittype), lastunitprice = VALUES(lastunitprice), status = \'A\', updateddatetime = VALUES(updateddatetime)',
                [$userID, $shopID, $name, $unitType, $price, $now, $now]
            );
        }

        $row = $db->table('shopitem si')
            ->select('si.sessionid AS id, si.shopsessionid AS shop, sh.name AS shopname, si.name, si.unittype AS unit,
                      si.lastunitprice AS price, si.usecount AS uses', false)
            ->join('shop sh', 'sh.sessionid = si.shopsessionid', 'left')
            ->where(['si.usersessionid' => $userID, 'si.shopsessionid' => $shopID, 'si.name' => $name])
            ->get()->getRowArray();

        return ['success' => true, 'data' => $row];
    }

    /** Removes a saved item from the list (purchases that used it are not changed). */
    protected function shopItemDelete(string $userID, $itemID)
    {
        if(!$this->isSessionID($itemID)){
            return $this->paymentError('0106', 'Shop Item', 'That saved item was not found. Reload the page and try again.');
        }

        if(!$this->cartReady()){
            return $this->paymentError('0104', 'Shopping Cart', 'The shopping cart needs the 2026_12_14_shopping_cart migration. Run it, then reload the page.');
        }

        $db = \Config\Database::connect();
        $db->table('shopitem')
            ->where(['sessionid' => $itemID, 'usersessionid' => $userID, 'status' => 'A'])
            ->update(['status' => 'D', 'updateddatetime' => time()]);

        if($db->affectedRows() < 1){
            return $this->paymentError('0106', 'Shop Item', 'That saved item was not found. Reload the page and try again.');
        }

        return ['success' => true, 'data' => ['id' => $itemID]];
    }

    /** After a purchase: each bought item is saved for the shop with the price just paid. */
    protected function rememberShopItems(string $userID, string $shopID, array $lines): void
    {
        $db = \Config\Database::connect();
        $now = time();
        $seen = [];

        foreach ($lines as $line) {
            $name = mb_substr($line['name'], 0, 50);
            $key = mb_strtolower($name);

            if(isset($seen[$key])){
                continue;   // the same item twice in one cart counts as one purchase
            }

            $seen[$key] = true;
            $db->query(
                'INSERT INTO `shopitem` (usersessionid, shopsessionid, name, unittype, lastunitprice, usecount, status, createddatetime, updateddatetime)
                 VALUES (?, ?, ?, COALESCE(NULLIF(?, \'\'), \'pcs\'), ?, 1, \'A\', ?, ?)
                 ON DUPLICATE KEY UPDATE unittype = IF(? = \'\', unittype, VALUES(unittype)), lastunitprice = VALUES(lastunitprice),
                                         usecount = usecount + 1, status = \'A\', updateddatetime = VALUES(updateddatetime)',
                // The older purchase form sends no unit: a saved item then keeps the unit it had
                [$userID, $shopID, $name, $line['unit_type'], $line['unit_price'], $now, $now, $line['unit_type']]
            );
        }
    }

    /**
     * The schedule the shared form sends: {schedule: {type, period, startdate, initial_payment}}.
     * The older forms sent scheduled_info or collection_plan; both still work.
     */
    protected function scheduleInput(array $request)
    {
        return $request['schedule'] ?? $request['scheduled_info'] ?? $request['collection_plan'] ?? '';
    }

    /** Map the shared payload's keys onto the names the schedule code uses; other input is returned unchanged. */
    protected function canonicalSchedule($raw): array
    {
        if(!is_array($raw)){
            return [];
        }

        $map = ['type' => 'schedule_type', 'startdate' => 'start_date', 'initial_payment' => 'make_initial_payment'];

        foreach ($map as $shared => $legacy) {
            if(isset($raw[$shared]) && !isset($raw[$legacy])){
                $raw[$legacy] = $raw[$shared];
            }
        }

        return $raw;
    }

    /** Normalise the schedule posted by the forms; null when the payment is not scheduled. */
    protected function normaliseSchedule($raw)
    {
        $raw = $this->canonicalSchedule($raw);

        if(!is_array($raw) || $raw === []){
            return null;
        }

        $type = strtoupper((string) ($raw['schedule_type'] ?? 'M'));

        if(!isset($this->periodic[$type]) && $type !== 'C'){
            $type = 'M';
        }

        return [
            'schedule_type' => $type,
            'period' => ($type === 'C') ? 0 : max(1, (int) ($raw['period'] ?? 1)),
            'start_date' => $this->validDate($raw['start_date'] ?? '') ?? date('Y-m-d'),
            'make_initial_payment' => filter_var($raw['make_initial_payment'] ?? false, FILTER_VALIDATE_BOOLEAN)
        ];
    }

    /**
     * Split an amount into $period installments in cents. The last installment absorbs
     * the rounding remainder, so the parts always add up exactly to $amount.
     */
    protected function installmentAmounts(float $amount, int $period): array
    {
        $installment = floor($amount / $period * 100) / 100;
        $parts = array_fill(0, $period, $installment);
        $parts[$period - 1] = round($amount - $installment * ($period - 1), 2);

        return $parts;
    }

    /**
     * Creates a payment plan and its installments (all unpaid - the first one is
     * paid through recordPayment() so it gets a payment + transaction like any
     * other payment). Installments are split so they add up exactly to $amount.
     */
    protected function paymentPlanInitProccess($userID, $link, $linkID, $scheduled_info, $amount, $description = '')
    {
        $schedule = $this->normaliseSchedule($scheduled_info);
        $amount = $this->toAmount($amount);

        if($schedule === null || $amount === null || $amount <= 0){
            return $this->paymentError('0044', 'Payment Plan', 'Invalid payment schedule.');
        }

        $type = $schedule['schedule_type'];
        $period = $schedule['period'];
        $start_date = $schedule['start_date'];
        $end_date = ($period > 0) ? $this->addPeriod($start_date, $type, $period - 1) : $start_date;
        $now = time();

        $newPaymentPlan = $this->insertDatatoDB('paymentplan', [
            'PaymentPlanLink' => $link,
            'PaymentPlanLinkSessionID' => mb_substr((string) $linkID, 0, 32),
            'PaymentPlan' => $type,
            'PaymentPlanPeriod' => $period,
            'PaymentPlanRate' => 0,
            'PaymentPlanStartDate' => $start_date,
            'PaymentPlanStartDateTime' => strtotime($start_date),
            'PaymentPlanEndDate' => $end_date,
            'PaymentPlanEndDateTime' => strtotime($end_date),
            'PaymentPlanCreatedDateTime' => $now,
            'PaymentPlanUpdatedDateTime' => $now,
            'PaymentPlanStatus' => 'A',
            'PaymentPlanDescription' => mb_substr((string) $description, 0, 100),
            'PaymentPlanAmount' => $amount,
            'PaymentPlanDirection' => ($link === 'income') ? 'IN' : 'OUT',
            'UserSessionID' => $userID
        ]);

        if(isset($newPaymentPlan['error_id'])){
            return $newPaymentPlan;
        }

        $planInfo = $this->getDatafromDB(
                        ['paymentplan'],
                        ['PaymentPlanID' => $newPaymentPlan['id']],
                        ['PaymentPlanSessionID']
                    );

        if(isset($planInfo['error_id'])){
            return $planInfo;
        }

        $planInfo['Payables'] = [];

        if($period > 0){
            $dueAmounts = $this->installmentAmounts($amount, $period);

            for ($no = 0; $no < $period; $no++) {
                $due_date = $this->addPeriod($start_date, $type, $no);
                $dueAmount = $dueAmounts[$no];

                $newPayable = $this->insertDatatoDB('payable', [
                    'PaymentPlanSessionID' => $planInfo['PaymentPlanSessionID'],
                    'PayableDueDate' => $due_date,
                    'PayableDueDateTime' => strtotime($due_date),
                    'PayableDueAmount' => $dueAmount,
                    'PayablePaidAmount' => 0,
                    'PayableStatus' => 'P',
                    'PayableCreatedDateTime' => $now,
                    'PayableUpdatedDateTime' => $now
                ]);

                if(isset($newPayable['error_id'])){
                    return $newPayable;
                }

                $payable = $this->getDatafromDB(['payable'], ['PayableID' => $newPayable['id']], ['PayableSessionID']);

                if(isset($payable['error_id'])){
                    return $payable;
                }

                $planInfo['Payables'][] = ['PayableSessionID' => $payable['PayableSessionID'], 'PayableDueDate' => $due_date, 'PayableDueAmount' => $dueAmount];
            }

            $planInfo['PaidAmount'] = $planInfo['Payables'][0]['PayableDueAmount'];
        }else{
            $planInfo['PaidAmount'] = $amount;
        }

        return ['success' => true, 'data' => $planInfo];
    }

    /**
     * Pay in full now, or create an installment plan and (optionally) pay the
     * first installment now. All payments go through recordPayment().
     *
     * $p: direction, account, method, budget, amount, category, description, reference,
     *     link_type, link_id, plan_link ('purchase' | 'expense' | 'income')
     */
    protected function payOrSchedule(string $userID, array $p, $schedule)
    {
        if($schedule === null){
            return $this->recordPayment($userID, $p + ['settlement' => 'FULL']);
        }

        $plan = $this->paymentPlanInitProccess($userID, $p['plan_link'], $p['link_id'] ?? '', $schedule, $p['amount'], $p['description'] ?? '');

        if(isset($plan['error_id'])){
            return $plan;
        }

        $result = ['PaymentPlan' => $plan['data'], 'Payment' => null];

        if($schedule['make_initial_payment']){
            $payment = $p;
            $payment['link_type'] = 'paymentplan';
            $payment['link_id'] = $plan['data']['PaymentPlanSessionID'];

            if(!empty($plan['data']['Payables'])){
                $first = $plan['data']['Payables'][0];
                $payment['amount'] = $first['PayableDueAmount'];
                $payment['settlement'] = (count($plan['data']['Payables']) > 1) ? 'INSTALLMENT' : 'FULL';
                $payment['allocations'] = [['payable' => $first['PayableSessionID'], 'amount' => $first['PayableDueAmount']]];
                $payment['date'] = min($first['PayableDueDate'], date('Y-m-d'));
            }else{
                $payment['settlement'] = 'FULL';
            }

            $paid = $this->recordPayment($userID, $payment);

            if(isset($paid['error_id'])){
                return $paid;
            }

            $result['Payment'] = $paid['data'];
        }

        return ['success' => true, 'data' => $result];
    }

    public function externalPaymentInitProccess($userID, $amount, $external_pay_type, $external_data_list)
    {
        if($external_pay_type == 'T'){
            $external_data_list = is_array($external_data_list) ? $external_data_list : [];
            $now = time();

            $newTravel = $this->insertDatatoDB('travel', [
                'UserSessionID' => $userID,
                'TravelDate' => date('Y-m-d'),
                'TravelCost' => $amount,
                'TravelTransportType' => mb_substr(trim((string) ($external_data_list['travel_mode'] ?? '')), 0, 50),
                'TravelFromLocation' => mb_substr(trim((string) ($external_data_list['from_location'] ?? '')), 0, 50),
                'TravelToLocation' => mb_substr(trim((string) ($external_data_list['to_location'] ?? '')), 0, 50),
                'TravelCreatedDateTime' => $now,
                'TravelUpdatedDateTime' => $now
            ]);

            if(isset($newTravel['error_id'])){
                return $newTravel;
            }

            return ['success' => true, 'data' => ['ExpenseSessionID' => (string) $newTravel['id']]];
        }

        return ['success' => true, 'data' => ['ExpenseSessionID' => random_string('alpha', 32)]];
    }
}
