<?php

namespace GlpiPlugin\Apcon;

use CommonDBTM;
use Session;

/**
 * Runner - the engine: resolve {{vars}}, call the API, map the JSON response,
 * cache it, optionally write values into GLPI fields, log, raise notifications,
 * and drive the CRON refresh.
 */
class Runner
{
    /** Replace {{var}} tokens from an asset's fields. $mode 'url' urlencodes. */
    public static function resolveVars(string $template, CommonDBTM $item, string $mode = 'url'): string
    {
        return (string)preg_replace_callback('/\{\{\s*([a-zA-Z0-9_\.]+)\s*\}\}/', static function ($m) use ($item, $mode) {
            $key = $m[1];
            $val = self::assetVar($item, $key);
            return $mode === 'url' ? rawurlencode($val) : $val;
        }, $template);
    }

    private static function assetVar(CommonDBTM $item, string $key): string
    {
        $f = $item->fields;
        switch ($key) {
            case 'serial':       return (string)($f['serial'] ?? '');
            case 'otherserial':  return (string)($f['otherserial'] ?? '');
            case 'name':         return (string)($f['name'] ?? '');
            case 'uuid':         return (string)($f['uuid'] ?? '');
            case 'manufacturer': return self::fkName('manufacturers_id', $f);
            case 'model':        return self::modelName($item);
        }
        return isset($f[$key]) ? (string)$f[$key] : '';
    }

    private static function fkName(string $col, array $f): string
    {
        if (empty($f[$col])) {
            return '';
        }
        $table = getTableNameForForeignKeyField($col);
        return $table ? (string)\Dropdown::getDropdownName($table, (int)$f[$col]) : '';
    }

    private static function modelName(CommonDBTM $item): string
    {
        foreach (array_keys($item->fields) as $col) {
            if (preg_match('/models_id$/', $col) && !empty($item->fields[$col])) {
                $t = getTableNameForForeignKeyField($col);
                if ($t) {
                    return (string)\Dropdown::getDropdownName($t, (int)$item->fields[$col]);
                }
            }
        }
        return '';
    }

    /** Cache freshness for a GET endpoint. */
    public static function isFresh(Endpoint $ep, string $itemtype, int $itemsId): bool
    {
        global $DB;
        $ttl = (int)($ep->fields['cache_ttl'] ?? 0);
        if ($ttl <= 0) {
            return false;
        }
        $row = $DB->request([
            'FROM'  => 'glpi_plugin_apcon_results',
            'WHERE' => ['plugin_apcon_endpoints_id' => $ep->getID(), 'itemtype' => $itemtype, 'items_id' => $itemsId],
        ])->current();
        if (!$row || empty($row['fetched_at'])) {
            return false;
        }
        return (strtotime((string)$row['fetched_at']) + $ttl) > time();
    }

    /**
     * Execute an endpoint for one asset.
     * @return array{ok:bool,status:int,values:array,error:string,cached:bool}
     */
    public static function run(Endpoint $ep, Connector $conn, string $itemtype, int $itemsId, int $usersId = 0, bool $force = false, string $action = 'fetch'): array
    {
        global $DB;
        $out = ['ok' => false, 'status' => 0, 'values' => [], 'error' => '', 'cached' => false];

        if (!class_exists($itemtype)) {
            return $out;
        }
        $item = new $itemtype();
        if (!$item->getFromDB($itemsId)) {
            return $out;
        }
        $method = strtoupper((string)($ep->fields['http_method'] ?? 'GET'));
        // An endpoint that maps a response is a "read" (cache + display + refresh
        // on cron) regardless of HTTP verb — Lenovo's warranty lookup is a POST.
        $isRead = !empty($ep->mappingRows());

        // Serve fresh cached values without hitting the API.
        if ($isRead && !$force && self::isFresh($ep, $itemtype, $itemsId)) {
            $row = $DB->request(['FROM' => 'glpi_plugin_apcon_results', 'WHERE' => ['plugin_apcon_endpoints_id' => $ep->getID(), 'itemtype' => $itemtype, 'items_id' => $itemsId]])->current();
            $out['ok'] = true;
            $out['cached'] = true;
            $out['status'] = (int)($row['http_status'] ?? 0);
            $out['values'] = json_decode((string)($row['payload'] ?? '[]'), true) ?: [];
            return $out;
        }

        $url  = rtrim((string)($conn->fields['base_url'] ?? ''), '/') . '/' . ltrim(self::resolveVars((string)($ep->fields['path'] ?? ''), $item, 'url'), '/');
        $body = $method === 'GET' ? null : self::resolveVars((string)($ep->fields['body_template'] ?? ''), $item, 'raw');

        $format = (string)($ep->fields['response_format'] ?? 'auto');
        $resp = ApiClient::call($conn, $method, $url, $body, $format);
        $out['status'] = $resp['status'];
        $out['error']  = $resp['error'];

        // Map response → values (JSON or XML, same path syntax).
        $values = [];
        if ($resp['ok'] && is_array($resp['data'])) {
            foreach ($ep->mappingRows() as $m) {
                $raw = JsonExtractor::get($resp['data'], (string)($m['path'] ?? ''));
                $val = self::formatValue($raw, (string)($m['format'] ?? 'text'));
                $values[] = ['label' => (string)($m['label'] ?? $m['path']), 'value' => $val, 'target' => (string)($m['target'] ?? ''), 'format' => (string)($m['format'] ?? 'text')];
                if ($val !== null && $val !== '' && !empty($m['target'])) {
                    self::writeToField($item, (string)$m['target'], (string)$val);
                }
            }
        }
        $out['ok']     = $resp['ok'];
        $out['values'] = $values;

        // Cache the values for any read endpoint (incl. data-fetching POST).
        if ($isRead && $resp['ok']) {
            $DB->updateOrInsert('glpi_plugin_apcon_results', [
                'payload'     => json_encode($values, JSON_UNESCAPED_UNICODE),
                'http_status' => $resp['status'],
                'fetched_at'  => date('Y-m-d H:i:s'),
            ], ['plugin_apcon_endpoints_id' => $ep->getID(), 'itemtype' => $itemtype, 'items_id' => $itemsId]);
        }

        self::log($ep->getID(), $itemtype, $itemsId, $action, $resp['status'], $resp['ok'], $resp['ok'] ? 'info' : 'error',
            $resp['ok'] ? __('OK', 'apcon') : ($resp['error'] ?: __('Błąd', 'apcon')), $usersId);

        self::evaluateNotify($ep, $conn, $itemtype, $itemsId, $values, $resp['ok']);

        return $out;
    }

    private static function formatValue(?string $raw, string $format): ?string
    {
        if ($raw === null || $raw === '') {
            return $raw;
        }
        if ($format === 'date' || $format === 'datetime') {
            $ts = strtotime($raw);
            if ($ts !== false) {
                return date($format === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s', $ts);
            }
        }
        return $raw;
    }

    /** Write a mapped value into a GLPI field: "infocom:warranty_date" or a column. */
    private static function writeToField(CommonDBTM $item, string $target, string $value): void
    {
        global $DB;
        $itemtype = $item->getType();
        $itemsId  = $item->getID();

        if (strpos($target, 'infocom:') === 0) {
            $field = substr($target, 8);
            if ($field === '') {
                return;
            }
            $ic = new \Infocom();
            if ($ic->getFromDBforDevice($itemtype, $itemsId)) {
                $ic->update(['id' => $ic->getID(), $field => $value]);
            } else {
                $ic->add(['itemtype' => $itemtype, 'items_id' => $itemsId, $field => $value]);
            }
            return;
        }

        $table = $item->getTable();
        if ($DB->fieldExists($table, $target)) {
            $item->update(['id' => $itemsId, $target => $value]);
        }
    }

    private static function evaluateNotify(Endpoint $ep, Connector $conn, string $itemtype, int $itemsId, array $values, bool $ok): void
    {
        if ((int)($ep->fields['notify_enabled'] ?? 0) !== 1) {
            return;
        }
        $op = (string)($ep->fields['notify_op'] ?? 'date_within');

        if ($op === 'error') {
            if (!$ok) {
                self::alert($ep, $conn, $itemtype, $itemsId, 'error', sprintf(__('Błąd zapytania „%s".', 'apcon'), $ep->fields['name']), 'err');
            }
            return;
        }
        if (!$ok) {
            return;
        }
        if ($op === 'always') {
            self::alert($ep, $conn, $itemtype, $itemsId, 'info', sprintf(__('Pobrano dane („%s").', 'apcon'), $ep->fields['name']), 'always');
            return;
        }
        // date_within
        $label = trim((string)($ep->fields['notify_field'] ?? ''));
        $days  = (int)($ep->fields['notify_value'] ?? 30);
        foreach ($values as $v) {
            if ($label !== '' && $v['label'] !== $label) {
                continue;
            }
            $ts = strtotime((string)$v['value']);
            if ($ts === false) {
                continue;
            }
            $left = (int)floor(($ts - time()) / 86400);
            if ($left <= $days) {
                $msg = $left < 0
                    ? sprintf(__('%1$s: minęła (%2$s)', 'apcon'), $v['label'], $v['value'])
                    : sprintf(__('%1$s za %2$d dni (%3$s)', 'apcon'), $v['label'], $left, $v['value']);
                self::alert($ep, $conn, $itemtype, $itemsId, 'warning', $msg, 'd:' . $v['value']);
            }
            if ($label !== '') {
                break;
            }
        }
    }

    /** Raise an alert (in-app log + best-effort email), de-duplicated per condition. */
    private static function alert(Endpoint $ep, Connector $conn, string $itemtype, int $itemsId, string $level, string $message, string $sig): void
    {
        global $DB;
        $hash = md5($ep->getID() . '|' . $itemtype . '|' . $itemsId . '|' . $sig);
        $row  = $DB->request(['SELECT' => 'alert_hash', 'FROM' => 'glpi_plugin_apcon_results', 'WHERE' => ['plugin_apcon_endpoints_id' => $ep->getID(), 'itemtype' => $itemtype, 'items_id' => $itemsId]])->current();
        if ($row && ($row['alert_hash'] ?? '') === $hash) {
            return; // already alerted for this exact condition
        }

        self::log($ep->getID(), $itemtype, $itemsId, 'alert', 0, true, $level, $message, 0);

        $DB->update('glpi_plugin_apcon_results', ['alert_hash' => $hash],
            ['plugin_apcon_endpoints_id' => $ep->getID(), 'itemtype' => $itemtype, 'items_id' => $itemsId]);

        $to = trim((string)($conn->fields['notify_email'] ?? ''));
        if ($to !== '') {
            self::sendEmail($to, $itemtype, $itemsId, $message);
        }
    }

    private static function sendEmail(string $to, string $itemtype, int $itemsId, string $message): void
    {
        try {
            $name = '';
            if (class_exists($itemtype)) {
                $obj = new $itemtype();
                if ($obj->getFromDB($itemsId)) {
                    $name = (string)($obj->fields['name'] ?? '');
                }
            }
            $subject = '[APCON] ' . $message;
            $bodyTxt = $message . "\n\n" . sprintf(__('Sprzęt: %1$s (%2$s #%3$d)', 'apcon'), $name, $itemtype, $itemsId);
            $mailer = new \GLPIMailer();
            $email  = new \Symfony\Component\Mime\Email();
            $email->to($to)->subject($subject)->text($bodyTxt);
            $mailer->send($email);
        } catch (\Throwable $e) {
            // best-effort; in-app alert already recorded
        }
    }

    private static function log(int $endpointId, string $itemtype, int $itemsId, string $action, int $status, bool $ok, string $level, string $message, int $usersId): void
    {
        global $DB;
        $DB->insert('glpi_plugin_apcon_logs', [
            'plugin_apcon_endpoints_id' => $endpointId,
            'itemtype'      => $itemtype,
            'items_id'      => $itemsId,
            'action'        => $action,
            'http_status'   => $status,
            'is_ok'         => $ok ? 1 : 0,
            'level'         => $level,
            'message'       => $message,
            'users_id'      => $usersId,
            'date_creation' => date('Y-m-d H:i:s'),
        ]);
    }

    // ---- CRON ----
    public static function runCron(\CronTask $task): int
    {
        global $DB;
        $cap  = 300;
        $done = 0;

        foreach ($DB->request(['FROM' => Endpoint::getTable(), 'WHERE' => ['cron_enabled' => 1]]) as $er) {
            $ep = new Endpoint();
            if (!$ep->getFromDB((int)$er['id'])) {
                continue;
            }
            $conn = new Connector();
            if (!$conn->getFromDB((int)$ep->fields['plugin_apcon_connectors_id']) || (int)$conn->fields['is_active'] !== 1) {
                continue;
            }
            foreach ($conn->itemtypesList() as $itemtype) {
                foreach (self::assetIds($itemtype, $cap) as $iid) {
                    if ($done >= $cap) {
                        $task->addVolume($done);
                        return $done > 0 ? 1 : 0;
                    }
                    if (self::isFresh($ep, $itemtype, $iid)) {
                        continue;
                    }
                    self::run($ep, $conn, $itemtype, $iid, 0, false, 'cron');
                    $done++;
                }
            }
        }
        $task->addVolume($done);
        return $done > 0 ? 1 : 0;
    }

    /** @return int[] asset ids for an itemtype (custom-asset aware). */
    private static function assetIds(string $itemtype, int $limit): array
    {
        global $DB;
        if (!class_exists($itemtype)) {
            return [];
        }
        $table = getTableForItemType($itemtype);
        if ($table === '' || !$DB->tableExists($table)) {
            return [];
        }
        $where = [];
        if ($DB->fieldExists($table, 'is_deleted')) {
            $where['is_deleted'] = 0;
        }
        if ($DB->fieldExists($table, 'is_template')) {
            $where['is_template'] = 0;
        }
        if (preg_match('/^Glpi\\\\CustomAsset\\\\(.+)Asset$/', $itemtype, $m) && $DB->fieldExists($table, 'assets_assetdefinitions_id')) {
            $def = $DB->request(['SELECT' => 'id', 'FROM' => 'glpi_assets_assetdefinitions', 'WHERE' => ['system_name' => $m[1]], 'LIMIT' => 1])->current();
            if ($def) {
                $where['assets_assetdefinitions_id'] = (int)$def['id'];
            }
        }
        $ids = [];
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => $table, 'WHERE' => $where, 'LIMIT' => $limit]) as $r) {
            $ids[] = (int)$r['id'];
        }
        return $ids;
    }
}
