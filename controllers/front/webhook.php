<?php

class CoinremitterWebhookModuleFrontController extends ModuleFrontController
{

   public function init()
   {
      $this->ajax = true;
      parent::init();
      switch ($_SERVER['REQUEST_METHOD']) {
         case 'GET':
            $this->processGetRequest();
            break;
         case 'POST':
            $this->processPostRequest();
            break;
         default:
            // throw some error or whatever
      }
   }

   public function processGetRequest()
   {

      $this->ajaxRender(json_encode([
         'success' => true,
         'operation' => 'get',
         'message' => 'You should not be here',
      ]));
   }

   public function processPostRequest()
   {

      $logger = new FileLogger(0); //0 == debug level, logDebug() won’t work without this.
      $logger->setFilename(_PS_ROOT_DIR_ . "/var/logs/debug.log");
      $logger->logDebug("");
      $logger->logDebug("");
      $logger->logDebug("");
      $logger->logDebug("");
      $logger->logDebug("");
      date_default_timezone_set("UTC");
      $logger->logDebug("Webhook Called");
      $post = Tools::getAllValues();
      $logger->logDebug($post);

      $db = Db::getInstance();
      $invoice = new CR_Invoice();

      if (empty($post['address']) || empty($post['coin_symbol']) || empty($post['type']) || empty($post['id'])) {
         $logger->logDebug("Invalid webhook data");
         return "Invalid webhook data";
      }

      $address = pSQL($post['address']);
      $coin = pSQL($post['coin_symbol']);
      $id = trim((string) $post['id']);

      $logger->logDebug("Address " . $address);
      $sql = "SELECT * FROM `coinremitter_orders` WHERE `payment_address`= '" . $address . "' LIMIT 1";
      $result = $db->executeS($sql);
      $logger->logDebug($sql);
      if (empty($result)) {
         $logger->logDebug("Address Not Found");
         return;
      }
      $logger->logDebug('Step ->1');
      $coinremitterOrder = $result[0];
      $coinremitterOrder['transaction_meta'] = $coinremitterOrder['transaction_meta'] ? json_decode($coinremitterOrder['transaction_meta'], true) : [];
      $logger->logDebug($coinremitterOrder);
      if ($coinremitterOrder['coin_symbol'] != $coin) {
         $logger->logDebug('Stwp ->2');
         $logger->logDebug("Coin Not Matched");
         return;
      }

      $logger->logDebug('Stwp ->3');
      $expire_on = $coinremitterOrder['expiry_date'];
      $order_id = $coinremitterOrder['order_id'];
      $order = new Order((int) $order_id);
      if (!Validate::isLoadedObject($order)) {
         $logger->logDebug("Order Not Found");
         return;
      }
      $logger->logDebug('Stwp ->4');
      $logger->logDebug('Stwp ->5');
      $sql = "SELECT * FROM `coinremitter_wallets` WHERE `coin_symbol`= '" . $coin . "'";
      $resultWallet = $db->executeS($sql);
      if (empty($resultWallet)) {
         $logger->logDebug("Wallet Not Found");
         return;
      }
      $logger->logDebug('Stwp ->6');

      $wallet = $resultWallet[0];
      $requestParam = [
         "api_key" => $wallet['api_key'],
         "password" => $invoice->decrypt($wallet['password']),
         "coin" => $coin,
         "id" => $id,
      ];
      $transaction = $invoice->CR_getTransaction($requestParam);

      if (!isset($transaction) || !$transaction['success'] || empty($transaction['data'])) {
         $logger->logDebug("Transaction Not Found");
         return;
      }
      $transactionData = $transaction['data'];
      if ($transactionData['type'] != 'receive') {
         $logger->logDebug("Transaction Type Not Matched");
         return "Transaction Type Not Matched";
      }

      if (strtolower($transactionData['address']) != strtolower($coinremitterOrder['payment_address'])) {
         return 'Invalid Address';
      }

      $order_status = $order->current_state;
      $logger->logDebug("PRESTASHOP Order Status: " . $order_status);

      // Check if the order is cancelled or refunded (and not already expired), if so, do not update the order status
      if ($coinremitterOrder['order_status'] != ORDER_STATUS_CODE['expired'] && ($order_status == Configuration::get('PS_OS_CANCELED') || $order_status == Configuration::get('PS_OS_REFUND'))) {
         $logger->logDebug('Order is cancelled or refunded, skipping update.');

         $sql = "UPDATE `coinremitter_orders` SET `order_status`=" . ORDER_STATUS_CODE['cancelled'] . " WHERE `payment_address`= '" . $address . "'";
         $db->execute($sql);

         return 'Order is cancelled or refunded, skipping update.';
      }

      // if (empty($coinremitterOrder['transaction_meta']) && $coinremitterOrder['order_status'] == ORDER_STATUS_CODE['pending'] && $expire_on != "") {
      if (($coinremitterOrder['order_status'] == ORDER_STATUS_CODE['pending'] || $coinremitterOrder['order_status'] == ORDER_STATUS_CODE['under_paid']) && $expire_on != "") {
         $logger->logDebug('Stwp ->7');
         $txTimestamp = !empty($transactionData['date']) ? strtotime($transactionData['date']) : strtotime(date("Y-m-d H:i:s"));
         $expireTimestamp = strtotime($expire_on);
         if ($txTimestamp > $expireTimestamp && ($order_status == Configuration::get('PS_OS_BANKWIRE') || $order_status == 10 || $order_status == 6)) {
            $logger->logDebug('Stwp ->8');
            $sql = "UPDATE `coinremitter_orders` SET `order_status`=" . ORDER_STATUS_CODE['expired'] . " WHERE `payment_address`= '" . $address . "'";
            $db->execute($sql);
            $this->orderCancel($order_id);
            return 'Order Expired';
         }
      }

      $logger->logDebug('Stwp ->9');
      // Comment out to process the transaction greater than minimum order amount which is set as minimum_invoice_amount
      // $fiat_amount = ($transactionData['amount'] * $coinremitterOrder['fiat_amount']) / $coinremitterOrder['crypto_amount'];
      // $minFiatAmount = $wallet['minimum_invoice_amount'];
      // if ($coinremitterOrder['fiat_symbol'] != 'USD') {
      //    $minFiatAmount = $wallet['minimum_invoice_amount'];
      // }
      // $minFiatAmount = number_format($minFiatAmount, 2, '.', '');
      // $fiat_amount = number_format($fiat_amount, 2, '.', '');
      // $currency = Currency::getIdByIsoCode($coinremitterOrder['fiat_symbol']);
      // $currency = new Currency($currency);
      // $fiat_amount = Tools::convertPrice($fiat_amount, $currency, false);
      // if ($fiat_amount < $minFiatAmount) {
      //    $logger->logDebug('Order amount is less than minimum amount');
      //    return 'Less than minimum amount';
      // }

      $logger->logDebug('Stwp ->10');
      $sql = "SELECT * FROM `coinremitter_orders` WHERE `payment_address`= '" . $address . "' LIMIT 1";
      $result = $db->executeS($sql);
      if (empty($result)) {
         $logger->logDebug("Address Not Found");
         return;
      }
      $coinremitterOrder = $result[0];
      $coinremitterOrder['transaction_meta'] = $coinremitterOrder['transaction_meta'] ? json_decode($coinremitterOrder['transaction_meta'], true) : [];
      $transactionInfo = $invoice->checkTransactionExists($coinremitterOrder['transaction_meta'], $transactionData['txid']);
      $trxMeta = $coinremitterOrder['transaction_meta'];
      $updateOrderRequired = false;
      if (empty($transactionInfo)) {
         $trxMeta[$transactionData['txid']] = $transactionData;
         $updateOrderRequired = true;
      }

      if (
         isset($trxMeta[$transactionData['txid']])
         && (int) $trxMeta[$transactionData['txid']]['status_code'] === 0
         && $transactionData['confirmations'] >= $transactionData['required_confirmations']
      ) {
         $trxMeta[$transactionData['txid']] = $transactionData;
         $trxMeta[$transactionData['txid']]['status_code'] = 1;
         $updateOrderRequired = true;
      }

      if (!$updateOrderRequired) {
         $logger->logDebug('Stwp ->11');
         return 'Order Not Updated';
      }

      $total_paid = 0;
      foreach ($trxMeta as $metaTrx) {
         if (isset($metaTrx['status_code']) && (int) $metaTrx['status_code'] === 1) {
            $total_paid += (float) $metaTrx['amount'];
         }
      }

      $body = array(
         'fiat'        => 'USD',
         'fiat_amount' => TRUNCATION_VALUE,
         'crypto'      => $coin,
      );
      $conversionRes = $invoice->CR_getFiatToCryptoRate($body);

      if (!isset($conversionRes) || !$conversionRes['success']) {
         $logger->logDebug('Stwp ->12');
         return 'Order Not Updated';
      }
      $truncationValue = $conversionRes['data'][0]['price'];
      $truncationValue = number_format($truncationValue, 4, '.', '');
      $total_fiat_paid = number_format(($total_paid * $coinremitterOrder['fiat_amount']) / $coinremitterOrder['crypto_amount'], 2, '.', '');
      $totalPaidWithTruncation = $total_paid + $truncationValue;

      $status = $coinremitterOrder['order_status'];
      if ($total_paid == $coinremitterOrder['crypto_amount']) {
         $status = ORDER_STATUS_CODE['paid'];
      } else if ($total_paid > $coinremitterOrder['crypto_amount']) {
         $status = ORDER_STATUS_CODE['over_paid'];
      } else if ($total_paid != 0 && $total_paid < $coinremitterOrder['crypto_amount']) {
         $status = ORDER_STATUS_CODE['under_paid'];
         if ($totalPaidWithTruncation >= $coinremitterOrder['crypto_amount']) {
            $status = ORDER_STATUS_CODE['paid'];
         }
      }

      if ($coinremitterOrder['order_status'] == ORDER_STATUS_CODE['expired']) {
         $logger->logDebug('Order already expired just update history.');
         $status = ORDER_STATUS_CODE['expired'];
      }

      $logger->logDebug("Total Crypto paid amount: " . $total_paid);
      $logger->logDebug("Order Status: " . $status);

      $trxMeta = json_encode($trxMeta);
      $sql = "UPDATE `coinremitter_orders` SET `paid_crypto_amount`=" . (float) $total_paid . ",`paid_fiat_amount`=" . (float) $total_fiat_paid . ",`order_status`=" . (int) $status . ",`transaction_meta`='" . pSQL($trxMeta) . "' WHERE `payment_address`='" . pSQL($coinremitterOrder['payment_address']) . "'";
      $db->query($sql);
      if ($status == ORDER_STATUS_CODE['paid'] || $status == ORDER_STATUS_CODE['over_paid']) {
         $logger->logDebug('Stwp ->13');
         $this->orderConfirm($order_id);
         return 'Order Paid';
      }
      return 'Order Updated';
   }

   public function orderCancel($order_id)
   {

      $ostate = 6; //canceled order status
      $order = new Order($order_id);
      $history = new OrderHistory();
      $history->id_order = $order->id;
      $history->id_employee = (int) 1;
      $history->id_order_state = (int) $ostate;
      $history->save();
      $history->changeIdOrderState($ostate, $order, true);
      $history->sendEmail($order);
   }

   public function orderConfirm($order_id)
   {

      $db = Db::getInstance();
      $order_id = pSQL($order_id);
      $sql = "SELECT * FROM coinremitter_orders WHERE order_id='" . $order_id . "'";
      $order = $db->executeS($sql);
      if (empty($order)) {
         return false;
      }
      $order = $order[0];
      if ($order['order_status'] != ORDER_STATUS_CODE["paid"] && $order['order_status'] != ORDER_STATUS_CODE['over_paid']) {
         return false;
      }
      $order = new Order($order_id);
      $accepted_payment_status = Configuration::get('coinremitter_order_status');
      $order_current_status = $order->current_state;
      if ($accepted_payment_status != $order_current_status) {
         $history = new OrderHistory();
         $history->id_order = $order->id;
         $history->id_employee = (int) 1;
         $history->id_order_state = $accepted_payment_status;
         $history->save();
         $history->changeIdOrderState($accepted_payment_status, $order, true);
         $history->sendEmail($order);
      }
      return true;
   }

   public function checkRaceCondition($transaction_id, $last_id)
   {
      $db = Db::getInstance();
      $transaction_id = pSQL($transaction_id);
      $last_id = pSQL($last_id);
      $sql = "SELECT transaction_id FROM coinremitter_webhook WHERE transaction_id= '" . $transaction_id . "'";
      $result = $db->executeS($sql);
      if (count($result) > 1) {
         $sql = "DELETE FROM coinremitter_webhook WHERE id= '" . $last_id . "'";
         $db->Execute($sql);
      }
   }
}
