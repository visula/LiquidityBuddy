<?php

namespace App\Controllers;

/**
 * Shopping cart: pick a shop, add items from the saved list (or new ones) with a unit,
 * quantity and price, give a common discount, and check out as one purchase.
 * Checkout posts to /js-request/payment/purchase (PurchaseController), the same path as
 * the purchase form, so the money still moves through recordPayment().
 */
class CartController extends PurchaseService
{
    /** GET /purchase/cart */
    public function cartPage()
    {
        $is_login = session()->get('is_login');

        if(!isset($is_login) || !$is_login){
            return redirect()->to(base_url('/login'));
        }

        $userID = $this->userAccess();
        $accounts = $this->rowsOf($this->activeAccountListAccessModule($userID));

        if($accounts === []){
            return redirect()->to(base_url('/account/add'))->with('status', 'Create an account before making a purchase.');
        }

        $data = [
            'StoredText' => [
                'Header' => 'Shopping Cart',
                'ScreenTitle' => 'Shopping Cart',
                'ErrorStatus' => 'Error Status: ',
            ]
        ];
        $data['Head'] = $this->commonHead();
        $data['CurrentID'] = 'purchase-cart';
        $data['accountInfo'] = ['accounts' => $accounts];
        $data['budgetInfo'] = $this->rowsOf($this->budgetList($userID));
        $data['paymentMethodInfo'] = $this->paymentMethodList($userID);
        $data['shopInfo'] = $this->shopOptions($userID);
        $data['cartReady'] = $this->cartReady();
        $data['shopItems'] = $this->shopItemList($userID);
        $data['unitTypes'] = $this->cartUnitTypes;
        $data['paymentPlan'] = $this->periodic;
        // The cart is kept in this browser between visits; the key is per user, not the user id itself
        $data['cartKey'] = 'lb-cart-' . substr(hash('sha256', 'cart|' . $userID), 0, 16);

        return view('Purchase/cart', $data);
    }

    /** POST /js-request/shop-item/save  {id?, shop, name, unit, price} */
    public function saveShopItem()
    {
        $userID = $this->apiUser();

        if($userID === null){
            return $this->apiUnauthorised();
        }

        return $this->apiResult($this->shopItemSave($userID, $this->handlePOSTBodyDataList()), 'Item saved');
    }

    /** POST /js-request/shop-item/delete  {id} */
    public function deleteShopItem()
    {
        $userID = $this->apiUser();

        if($userID === null){
            return $this->apiUnauthorised();
        }

        $request_data = $this->handlePOSTBodyDataList();

        return $this->apiResult($this->shopItemDelete($userID, (string) ($request_data['id'] ?? '')), 'Item removed');
    }
}
