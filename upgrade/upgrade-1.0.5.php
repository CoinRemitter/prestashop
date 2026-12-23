<?php
/**
 * 2007-2026 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Upgrade script to version 1.0.5
 * Automatically called once by PrestaShop core when the module is updated.
 *
 * @param Module $module
 * @return bool
 */
function upgrade_module_1_0_5($module)
{
    $logger = new FileLogger(0);
    $logger->setFilename(_PS_ROOT_DIR_ . "/var/logs/debug.log");

    $logger->logDebug("======================================================");
    $logger->logDebug("[Coinremitter UPGRADE 1.0.5] Upgrade script started.");
    $logger->logDebug("[Coinremitter UPGRADE 1.0.5] Module: " . $module->name . ", Version: " . $module->version);

    require_once dirname(__FILE__) . '/../CR/CR_Invoice.php';
    $invoice = new CR_Invoice();
    $db = Db::getInstance();

    // Legacy static constants used strictly for one-time upgrade of pre-1.0.5 wallets
    $legacyKey = 'coinremitter';
    $legacyIv  = 'Coinremitter__iv';
    $ciphering = 'AES-256-CBC';

    try {
        $tableCheck = $db->executeS("SHOW TABLES LIKE 'coinremitter_wallets'");
        if (empty($tableCheck)) {
            $logger->logDebug("[Coinremitter UPGRADE 1.0.5] Table coinremitter_wallets does not exist. Skipping.");
            $logger->logDebug("======================================================");
            return true;
        }

        $wallets = $db->executeS("SELECT id, password FROM `coinremitter_wallets`");
        if (!empty($wallets)) {
            $migratedCount = 0;
            foreach ($wallets as $wallet) {
                $rawCipher = $wallet['password'];

                // Check if already decryptable with the site key
                if ($invoice->decrypt($rawCipher) !== false) {
                    $logger->logDebug("[Coinremitter UPGRADE 1.0.5] Wallet ID " . $wallet['id'] . " is already encrypted with site key. Skipping.");
                    continue;
                }

                // Decrypt with legacy key
                $plainPassword = openssl_decrypt($rawCipher, $ciphering, $legacyKey, 0, $legacyIv);
                if ($plainPassword !== false && $plainPassword !== '') {
                    // Re-encrypt with modern site-specific key
                    $newCipher = $invoice->encrypt($plainPassword);
                    if ($newCipher) {
                        $db->execute("UPDATE `coinremitter_wallets` SET `password` = '" . pSQL($newCipher) . "' WHERE `id` = " . (int)$wallet['id']);
                        $migratedCount++;
                        $logger->logDebug("[Coinremitter UPGRADE 1.0.5] Wallet ID " . $wallet['id'] . " successfully migrated to site-specific key.");
                    }
                } else {
                    $logger->logDebug("[Coinremitter UPGRADE 1.0.5] Warning: Failed to decrypt Wallet ID " . $wallet['id'] . " with legacy key.");
                }
            }
            $logger->logDebug("[Coinremitter UPGRADE 1.0.5] Total migrated wallets: " . $migratedCount);
        } else {
            $logger->logDebug("[Coinremitter UPGRADE 1.0.5] No wallets found in database to migrate.");
        }
    } catch (\Exception $e) {
        $logger->logDebug("[Coinremitter UPGRADE 1.0.5] Exception during upgrade: " . $e->getMessage());
        return false;
    }

    $logger->logDebug("[Coinremitter UPGRADE 1.0.5] Upgrade script finished successfully.");
    $logger->logDebug("======================================================");

    return true;
}
