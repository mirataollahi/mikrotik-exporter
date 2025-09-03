<?php

namespace App\Exporter;

use App\Format\PrometheusFormatter;
use App\Logger\Logger;
use RouterOS\Client;
use RouterOS\Config;
use RouterOS\Exceptions\BadCredentialsException;
use RouterOS\Exceptions\ClientException;
use RouterOS\Exceptions\ConfigException;
use RouterOS\Exceptions\ConnectException;
use RouterOS\Exceptions\QueryException;
use RouterOS\Query;
use Throwable;

class MikrotikExporter
{
    /** Mikrotik client connection */
    public Client $client;

    /** Mikrotik configs instance */
    public Config $mikrotikConfig;

    /** Mikrotik metric exporter logger */
    public Logger $logger;

    /** Create instance of mikrotik exporter *
     * @throws ConfigException
     * @throws BadCredentialsException
     * @throws ClientException
     * @throws ConnectException
     * @throws QueryException
     */
    public function __construct()
    {
        $this->logger = new Logger();
        $this->mikrotikConfig = new Config([
            'host' => '192.168.88.1',
            'user' => 'admin',
            'pass' => 'v3640114r@wp+81Q7F+k3QY12!tUJ4rm2',
            'port' => 8728,
        ]);
        $this->client = new Client($this->mikrotikConfig);
    }

    /**
     * @param string $path
     * @return array
     */
    public function getMikrotikMetrics(string $path): array
    {
        return $this->getAllMetrics();
    }

    public function getMikrotikMetricsJson(string $path): string
    {
        $metrics = self::getMikrotikMetrics($path);
        return json_encode($metrics, JSON_PRETTY_PRINT);
    }

    public function getMikrotikMetricsPrometheus(string $path): string
    {
        $metrics = self::getMikrotikMetrics($path);
        return PrometheusFormatter::make($metrics);
    }


    /* ------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------ */

    /**
     * Execute a RouterOS query and return array (safe).
     * Returns [] if command fails; logs error (without throwing).
     */
    private function safeQuery(Query|string $query): array
    {
        try {
            if (is_string($query)) {
                $query = new Query($query);
            }
            return $this->client->query($query)->read() ?? [];
        } catch (Throwable $e) {
            $this->logger->error("RouterOS query failed: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Cast a numeric-ish field to int (bytes/packets/etc.), returns 0 when not present.
     */
    private function intField(array $row, string $key): int
    {
        if (!array_key_exists($key, $row)) {
            return 0;
        }
        $val = $row[$key];
        if (is_numeric($val)) {
            return (int)$val;
        }
        // strip possible non-digits (e.g., "12MiB")
        $num = preg_replace('/[^0-9\-]/', '', (string)$val);
        return is_numeric($num) ? (int)$num : 0;
    }

    /**
     * Cast boolean-like RouterOS flags.
     */
    private function boolField(array $row, string $key, bool $default = false): bool
    {
        if (!array_key_exists($key, $row)) {
            return $default;
        }
        $val = $row[$key];
        if (is_bool($val)) return $val;
        // RouterOS often uses "true"/"false" or "yes"/"no"
        $val = strtolower((string)$val);
        return in_array($val, ['true', 'yes', 'on', 'enabled', 'running', 'up'], true);
    }

    /* ------------------------------------------------------------
     * Core metrics
     * ------------------------------------------------------------ */

    /**
     * Get system resource metrics
     */
    public function getSystemResource(): array
    {
        try {
            $resource = $this->safeQuery('/system/resource/print')[0] ?? [];

            return [
                'uptime'            => $resource['uptime'] ?? null,
                'cpu_load'          => $this->intField($resource, 'cpu-load'),
                'cpu_count'         => $this->intField($resource, 'cpu-count'),
                'cpu_frequency'     => $this->intField($resource, 'cpu-frequency'),
                'free_memory'       => $this->intField($resource, 'free-memory'),
                'total_memory'      => $this->intField($resource, 'total-memory'),
                'free_hdd_space'    => $this->intField($resource, 'free-hdd-space'),
                'total_hdd_space'   => $this->intField($resource, 'total-hdd-space'),
                'board_name'        => $resource['board-name'] ?? null,
                'architecture'      => $resource['architecture-name'] ?? null,
                'version'           => $resource['version'] ?? null,
                'build_time'        => $resource['build-time'] ?? null,
                'write_sect_since_reboot' => $this->intField($resource, 'write-sect-since-reboot'),
                'write_sect_total'        => $this->intField($resource, 'write-sect-total'),
            ];
        } catch (Throwable $e) {
            $this->logger->error("Error fetching system resource: " . $e->getMessage());
            return [];
        }
    }

    /**
     * System health (temperature, voltage, current, fan, etc.) — if supported
     */
    public function getSystemHealth(): array
    {
        try {
            $health = $this->safeQuery('/system/health/print');
            if (empty($health)) {
                return [];
            }

            $out = [];
            // RouterOS may return multiple rows with 'name' and 'value' OR a single row with many keys.
            // Normalize both styles.
            if (isset($health[0]['name']) && isset($health[0]['value'])) {
                foreach ($health as $row) {
                    $k = strtolower(str_replace([' ', '-'], '_', $row['name'] ?? ''));
                    $out[$k] = $row['value'] ?? null;
                }
            } else {
                $row = $health[0];
                foreach ($row as $k => $v) {
                    $out[strtolower(str_replace([' ', '-'], '_', $k))] = $v;
                }
            }

            // Common aliases
            if (isset($out['temperature'])) {
                $out['temperature_c'] = (float)preg_replace('/[^0-9\.\-]/', '', (string)$out['temperature']);
            }
            if (isset($out['voltage'])) {
                $out['voltage_v'] = (float)preg_replace('/[^0-9\.\-]/', '', (string)$out['voltage']);
            }

            return $out;
        } catch (Throwable $e) {
            $this->logger->error("Error fetching system health: " . $e->getMessage());
            return [];
        }
    }

    /**
     * RouterBoard info (model, serial, firmware)
     */
    public function getRouterBoard(): array
    {
        try {
            $rb = $this->safeQuery('/system/routerboard/print')[0] ?? [];
            return [
                'model'           => $rb['model'] ?? null,
                'serial_number'   => $rb['serial-number'] ?? null,
                'firmware_type'   => $rb['firmware-type'] ?? null,
                'current_firmware'=> $rb['current-firmware'] ?? null,
                'upgrade_firmware'=> $rb['upgrade-firmware'] ?? null,
                'routerboard'     => $this->boolField($rb, 'routerboard'),
            ];
        } catch (Throwable $e) {
            $this->logger->error("Error fetching routerboard info: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Identity & clock (useful as labels in metrics systems)
     */
    public function getIdentityClock(): array
    {
        try {
            $id  = $this->safeQuery('/system/identity/print')[0] ?? [];
            $clk = $this->safeQuery('/system/clock/print')[0] ?? [];
            return [
                'identity'       => $id['name'] ?? null,
                'time'           => $clk['time'] ?? null,
                'date'           => $clk['date'] ?? null,
                'time_zone'      => $clk['time-zone-name'] ?? ($clk['time-zone'] ?? null),
                'gmt_offset'     => $clk['gmt-offset'] ?? null,
            ];
        } catch (Throwable $e) {
            $this->logger->error("Error fetching identity/clock: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get interface metrics (bytes/packets/errors/drops + state)
     */
    public function getInterfaces(): array
    {
        try {
            $interfaces = $this->safeQuery('/interface/print');
            if (empty($interfaces)) {
                return [];
            }

            // Try to enrich with ethernet-specific fields (link-downs, sfp fields) if available
            $ether = [];
            $etherRows = $this->safeQuery('/interface/ethernet/print');
            foreach ($etherRows as $er) {
                if (!isset($er['name'])) continue;
                $ether[$er['name']] = $er;
            }

            $result = [];
            foreach ($interfaces as $if) {
                $name = $if['name'] ?? null;
                if ($name === null) {
                    // skip unnamed
                    continue;
                }

                $disabled = $this->boolField($if, 'disabled');
                $running  = $this->boolField($if, 'running');

                $res = [
                    'type'        => $if['type'] ?? null,
                    'mtu'         => $this->intField($if, 'mtu'),
                    'status'      => $disabled ? 'down' : ($running ? 'up' : 'unknown'),
                    'running'     => $running,
                    'disabled'    => $disabled,

                    'rx_bytes'    => $this->intField($if, 'rx-byte'),
                    'tx_bytes'    => $this->intField($if, 'tx-byte'),
                    'rx_packets'  => $this->intField($if, 'rx-packet'),
                    'tx_packets'  => $this->intField($if, 'tx-packet'),
                    'rx_errors'   => $this->intField($if, 'rx-error'),
                    'tx_errors'   => $this->intField($if, 'tx-error'),
                    'rx_drops'    => $this->intField($if, 'rx-drop'),
                    'tx_drops'    => $this->intField($if, 'tx-drop'),
                ];

                // Merge ethernet-only extras if present
                if (isset($ether[$name])) {
                    $er = $ether[$name];
                    $res['link_downs']     = $this->intField($er, 'link-downs');
                    $res['auto_negotiation'] = $this->boolField($er, 'auto-negotiation', true);
                    if (isset($er['rate']))       $res['rate']       = $er['rate'];
                    if (isset($er['full-duplex']))$res['full_duplex']= $this->boolField($er, 'full-duplex');
                    if (isset($er['sfp-module-present'])) $res['sfp_module_present'] = $this->boolField($er, 'sfp-module-present');
                }

                $result[$name] = $res;
            }

            return $result;
        } catch (Throwable $e) {
            $this->logger->error("Error fetching interfaces: " . $e->getMessage());
            return [];
        }
    }

    /**
     * IPv4 / IPv6 route counters (active/total)
     */
    public function getRoutes(): array
    {
        try {
            $v4All = $this->safeQuery('/ip/route/print');
            // Active filter: where active=yes
            $qActive = (new Query('/ip/route/print'))->where('active', 'yes');
            $v4Active = $this->safeQuery($qActive);

            // IPv6 if present
            $v6All = $this->safeQuery('/ipv6/route/print');
            $q6Active = (new Query('/ipv6/route/print'))->where('active', 'yes');
            $v6Active = $this->safeQuery($q6Active);

            return [
                'ipv4_total'  => count($v4All),
                'ipv4_active' => count($v4Active),
                'ipv6_total'  => count($v6All),
                'ipv6_active' => count($v6Active),
            ];
        } catch (Throwable $e) {
            $this->logger->error("Error fetching routes: " . $e->getMessage());
            return [];
        }
    }

    /**
     * DHCP stats: servers, leases (total/bound), conflicts
     */
    public function getDhcp(): array
    {
        try {
            $servers = $this->safeQuery('/ip/dhcp-server/print');
            $leases  = $this->safeQuery('/ip/dhcp-server/lease/print');

            $bound = 0; $blocked = 0; $conflict = 0; $expired = 0; $offered = 0;
            foreach ($leases as $l) {
                $status = strtolower((string)($l['status'] ?? ''));
                if ($status === 'bound')   $bound++;
                elseif ($status === 'blocked') $blocked++;
                elseif ($status === 'conflict') $conflict++;
                elseif ($status === 'expired')  $expired++;
                elseif ($status === 'offered')  $offered++;
            }

            return [
                'servers'         => count($servers),
                'leases_total'    => count($leases),
                'leases_bound'    => $bound,
                'leases_offered'  => $offered,
                'leases_expired'  => $expired,
                'leases_blocked'  => $blocked,
                'leases_conflict' => $conflict,
            ];
        } catch (Throwable $e) {
            $this->logger->error("Error fetching DHCP stats: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Firewall rule counters (filter/nat/raw) — bytes/packets if stats available.
     * If the device/permissions don’t expose stats, we still return rule count.
     */
    public function getFirewall(): array
    {
        $out = [
            'filter' => ['rules' => 0, 'total_packets' => 0, 'total_bytes' => 0],
            'nat'    => ['rules' => 0, 'total_packets' => 0, 'total_bytes' => 0],
            'raw'    => ['rules' => 0, 'total_packets' => 0, 'total_bytes' => 0],
        ];

        try {
            // Filter
            $filter = $this->safeQuery('/ip/firewall/filter/print stats');
            if (empty($filter)) {
                // Some devices require explicit param format; try plain print
                $filter = $this->safeQuery('/ip/firewall/filter/print');
            }
            $out['filter']['rules'] = count($filter);
            foreach ($filter as $r) {
                $out['filter']['total_packets'] += $this->intField($r, 'packets');
                $out['filter']['total_bytes']   += $this->intField($r, 'bytes');
            }

            // NAT
            $nat = $this->safeQuery('/ip/firewall/nat/print stats');
            if (empty($nat)) $nat = $this->safeQuery('/ip/firewall/nat/print');
            $out['nat']['rules'] = count($nat);
            foreach ($nat as $r) {
                $out['nat']['total_packets'] += $this->intField($r, 'packets');
                $out['nat']['total_bytes']   += $this->intField($r, 'bytes');
            }

            // RAW
            $raw = $this->safeQuery('/ip/firewall/raw/print stats');
            if (empty($raw)) $raw = $this->safeQuery('/ip/firewall/raw/print');
            $out['raw']['rules'] = count($raw);
            foreach ($raw as $r) {
                $out['raw']['total_packets'] += $this->intField($r, 'packets');
                $out['raw']['total_bytes']   += $this->intField($r, 'bytes');
            }

            return $out;
        } catch (Throwable $e) {
            $this->logger->error("Error fetching firewall stats: " . $e->getMessage());
            return $out;
        }
    }

    /**
     * Queues: simple queues & queue tree totals (packets/bytes)
     */
    public function getQueues(): array
    {
        $out = [
            'simple'    => ['count' => 0, 'total_packets' => 0, 'total_bytes' => 0],
            'queueTree' => ['count' => 0, 'total_packets' => 0, 'total_bytes' => 0],
        ];

        try {
            $simple = $this->safeQuery('/queue/simple/print stats');
            if (empty($simple)) $simple = $this->safeQuery('/queue/simple/print');

            $out['simple']['count'] = count($simple);
            foreach ($simple as $q) {
                $out['simple']['total_packets'] += $this->intField($q, 'packets');
                $out['simple']['total_bytes']   += $this->intField($q, 'bytes');
            }

            $tree = $this->safeQuery('/queue/tree/print stats');
            if (empty($tree)) $tree = $this->safeQuery('/queue/tree/print');

            $out['queueTree']['count'] = count($tree);
            foreach ($tree as $q) {
                $out['queueTree']['total_packets'] += $this->intField($q, 'packets');
                $out['queueTree']['total_bytes']   += $this->intField($q, 'bytes');
            }

            return $out;
        } catch (Throwable $e) {
            $this->logger->error("Error fetching queue stats: " . $e->getMessage());
            return $out;
        }
    }

    /**
     * Wireless registrations (classic wireless) — per interface summary
     */
    public function getWireless(): array
    {
        try {
            $regs = $this->safeQuery('/interface/wireless/registration-table/print');
            if (empty($regs)) {
                return []; // no wireless package
            }

            $summary = [];
            foreach ($regs as $row) {
                $iface = $row['interface'] ?? 'unknown';
                if (!isset($summary[$iface])) {
                    $summary[$iface] = [
                        'stations'   => 0,
                        'avg_signal' => 0.0,
                        'min_signal' => null,
                        'max_signal' => null,
                    ];
                }

                $signal = (float)preg_replace('/[^0-9\.\-]/', '', (string)($row['signal-strength'] ?? $row['signal'] ?? 0));
                $summary[$iface]['stations']++;
                $summary[$iface]['avg_signal'] += $signal;

                $summary[$iface]['min_signal'] = $summary[$iface]['min_signal'] === null
                    ? $signal : min($summary[$iface]['min_signal'], $signal);
                $summary[$iface]['max_signal'] = $summary[$iface]['max_signal'] === null
                    ? $signal : max($summary[$iface]['max_signal'], $signal);
            }

            foreach ($summary as $iface => $s) {
                if ($s['stations'] > 0) {
                    $summary[$iface]['avg_signal'] = round($s['avg_signal'] / $s['stations'], 2);
                }
            }

            return $summary;
        } catch (Throwable $e) {
            $this->logger->error("Error fetching wireless registrations: " . $e->getMessage());
            return [];
        }
    }

    /**
     * CAPsMAN registrations (if controller is running on this device)
     */
    public function getCapsman(): array
    {
        try {
            $regs = $this->safeQuery('/caps-man/registration-table/print');
            if (empty($regs)) return [];

            $summary = [
                'total_stations' => 0,
                'by_interface'   => [],
            ];
            foreach ($regs as $row) {
                $summary['total_stations']++;
                $iface = $row['interface'] ?? 'unknown';
                if (!isset($summary['by_interface'][$iface])) {
                    $summary['by_interface'][$iface] = 0;
                }
                $summary['by_interface'][$iface]++;
            }
            return $summary;
        } catch (Throwable $e) {
            $this->logger->error("Error fetching CAPsMAN registrations: " . $e->getMessage());
            return [];
        }
    }

    /**
     * PPPoE / PPP active sessions (if used)
     */
    public function getPppActive(): array
    {
        try {
            $active = $this->safeQuery('/ppp/active/print');
            return [
                'active_sessions' => count($active),
            ];
        } catch (Throwable $e) {
            $this->logger->error("Error fetching PPP active: " . $e->getMessage());
            return [];
        }
    }

    /* ------------------------------------------------------------
     * Aggregation
     * ------------------------------------------------------------ */

    /**
     * Entry point: get all metrics
     */
    public function getAllMetrics(): array
    {
        return [
            'identity_clock'  => $this->getIdentityClock(),
            'routerboard'     => $this->getRouterBoard(),
            'system_resource' => $this->getSystemResource(),
            'system_health'   => $this->getSystemHealth(),

            'interfaces'      => $this->getInterfaces(),
            'routes'          => $this->getRoutes(),
            'dhcp'            => $this->getDhcp(),
            'firewall'        => $this->getFirewall(),
            'queues'          => $this->getQueues(),
            'wireless'        => $this->getWireless(),
            'capsman'         => $this->getCapsman(),
            'ppp'             => $this->getPppActive(),
        ];
    }
}
