<?php
/**
 * rz.pe Registry: WHMCS registrar module
 *
 * Registers, renews, transfers and manages .rz.pe domains through the rz.pe Reseller API.
 * Docs: https://api.rz.pe/
 *
 * Install: copy this folder to /modules/registrars/rzpe/ in your WHMCS,
 * then activate it under Configuration > System Settings > Domain Registrars.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/RzpeApi.php';

use WHMCS\Module\Registrar\Rzpe\RzpeApi;
use WHMCS\Module\Registrar\Rzpe\RzpeApiException;

/* -------------------------------------------------------------------------
 * Module meta and settings
 * ---------------------------------------------------------------------- */

function rzpe_MetaData()
{
    return [
        'DisplayName' => 'rz.pe Registry',
        'APIVersion'  => '1.1',
    ];
}

function rzpe_getConfigArray()
{
    return [
        'FriendlyName' => [
            'Type'  => 'System',
            'Value' => 'rz.pe Registry',
        ],
        'Description' => [
            'Type'  => 'System',
            'Value' => 'Register and manage .rz.pe domains. Get your API key from the rz.pe reseller panel: '
                     . '<a href="https://nic.rz.pe/reseller/" target="_blank">nic.rz.pe/reseller</a>. '
                     . 'Add this server\'s IP to the key\'s allowed IP list.',
        ],
        'ApiKey' => [
            'FriendlyName' => 'API Key',
            'Type'         => 'password',
            'Size'         => '80',
            'Default'      => '',
            'Description'  => 'Full key shown once when created, format rzk_xxxxxxxxxxxxxxxx.secret',
        ],
        'ApiUrl' => [
            'FriendlyName' => 'API URL',
            'Type'         => 'text',
            'Size'         => '60',
            'Default'      => 'https://api.rz.pe/v1',
            'Description'  => 'Leave as is unless told otherwise',
        ],
        'PrivacyDefault' => [
            'FriendlyName' => 'Privacy for every domain',
            'Type'         => 'yesno',
            'Default'      => 'on',
            'Description'  => 'Hide contact details on every new registration (recommended). Untick to hide them only when the customer orders ID Protection.',
        ],
        'LockOnRegister' => [
            'FriendlyName' => 'Lock new domains',
            'Type'         => 'yesno',
            'Default'      => 'on',
            'Description'  => 'Turn on the transfer lock right after registration and transfer',
        ],
    ];
}

/**
 * Shown as a "Test Connection" button in WHMCS 8 under Domain Registrars.
 */
function rzpe_config_validate($params)
{
    try {
        rzpe_api($params)->call('GET', '/ping');
    } catch (RzpeApiException $e) {
        if (class_exists('\\WHMCS\\Exception\\Module\\InvalidConfiguration')) {
            throw new \WHMCS\Exception\Module\InvalidConfiguration('rz.pe: ' . $e->getMessage());
        }
        throw new \Exception('rz.pe: ' . $e->getMessage());
    }
}

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

function rzpe_api(array $params)
{
    return new RzpeApi(
        isset($params['ApiKey']) ? trim($params['ApiKey']) : '',
        !empty($params['ApiUrl']) ? trim($params['ApiUrl']) : 'https://api.rz.pe/v1'
    );
}

/** Full domain name from WHMCS params, for example "acme.rz.pe". */
function rzpe_domain(array $params)
{
    if (!empty($params['domainObj']) && is_object($params['domainObj']) && method_exists($params['domainObj'], 'getDomain')) {
        return strtolower($params['domainObj']->getDomain());
    }
    return strtolower(trim($params['sld']) . '.' . ltrim(trim($params['tld']), '.'));
}

function rzpe_error($e)
{
    return ['error' => $e instanceof \Exception ? $e->getMessage() : (string) $e];
}

/** WHMCS phone to registry format +CC.NUMBER */
function rzpe_phone(array $p, $prefix = '')
{
    $full = isset($p[$prefix . 'fullphonenumber']) ? trim($p[$prefix . 'fullphonenumber']) : '';
    if ($full !== '' && preg_match('/^\+\d{1,3}\.\d{4,14}$/', $full)) {
        return $full;
    }
    $cc = isset($p[$prefix . 'phonecc']) ? preg_replace('/\D/', '', $p[$prefix . 'phonecc']) : '';
    $num = isset($p[$prefix . 'phonenumber']) ? preg_replace('/\D/', '', $p[$prefix . 'phonenumber']) : '';
    if ($num === '' && $full !== '') {
        return $full;
    }
    if ($num === '') {
        return '';
    }
    if ($cc === '') {
        return strlen($num) === 10 ? '+91.' . $num : $num;
    }
    if (strpos($num, $cc) === 0 && strlen($num) > 10) {
        $num = substr($num, strlen($cc));
    }
    return '+' . $cc . '.' . $num;
}

/** Contact payload from WHMCS order params (registrant fields have no prefix). */
function rzpe_contact_from_params(array $p, $prefix = '', $disclose = false)
{
    $name = trim((isset($p[$prefix . 'firstname']) ? $p[$prefix . 'firstname'] : '') . ' ' . (isset($p[$prefix . 'lastname']) ? $p[$prefix . 'lastname'] : ''));
    $street = trim((isset($p[$prefix . 'address1']) ? $p[$prefix . 'address1'] : '') . ', ' . (isset($p[$prefix . 'address2']) ? $p[$prefix . 'address2'] : ''), ', ');
    return [
        'name'     => $name,
        'org'      => isset($p[$prefix . 'companyname']) ? $p[$prefix . 'companyname'] : '',
        'email'    => isset($p[$prefix . 'email']) ? $p[$prefix . 'email'] : '',
        'phone'    => rzpe_phone($p, $prefix),
        'street'   => $street,
        'city'     => isset($p[$prefix . 'city']) ? $p[$prefix . 'city'] : '',
        'state'    => isset($p[$prefix . 'fullstate']) && $p[$prefix . 'fullstate'] !== '' ? $p[$prefix . 'fullstate'] : (isset($p[$prefix . 'state']) ? $p[$prefix . 'state'] : ''),
        'postcode' => isset($p[$prefix . 'postcode']) ? $p[$prefix . 'postcode'] : '',
        'country'  => isset($p[$prefix . 'countrycode']) ? strtoupper($p[$prefix . 'countrycode']) : (isset($p[$prefix . 'country']) ? strtoupper($p[$prefix . 'country']) : ''),
        'disclose' => (bool) $disclose,
    ];
}

/** Contact payload from the WHMCS "Contact Information" page fields. */
function rzpe_contact_from_form(array $c, $disclose)
{
    $street = trim((isset($c['Address 1']) ? $c['Address 1'] : '') . ', ' . (isset($c['Address 2']) ? $c['Address 2'] : ''), ', ');
    $phone = isset($c['Phone Number']) ? trim($c['Phone Number']) : '';
    if ($phone !== '' && !preg_match('/^\+\d{1,3}\.\d{4,14}$/', $phone)) {
        $digits = preg_replace('/\D/', '', $phone);
        if (strlen($digits) === 10) {
            $phone = '+91.' . $digits;
        } elseif (strlen($digits) === 12 && strpos($digits, '91') === 0) {
            $phone = '+91.' . substr($digits, 2);
        }
    }
    return [
        'name'     => trim((isset($c['First Name']) ? $c['First Name'] : '') . ' ' . (isset($c['Last Name']) ? $c['Last Name'] : '')),
        'org'      => isset($c['Company Name']) ? $c['Company Name'] : '',
        'email'    => isset($c['Email Address']) ? $c['Email Address'] : '',
        'phone'    => $phone,
        'street'   => $street,
        'city'     => isset($c['City']) ? $c['City'] : '',
        'state'    => isset($c['State']) ? $c['State'] : '',
        'postcode' => isset($c['Postcode']) ? $c['Postcode'] : '',
        'country'  => isset($c['Country']) ? strtoupper($c['Country']) : '',
        'disclose' => (bool) $disclose,
    ];
}

/** Registry contact to the WHMCS "Contact Information" layout. */
function rzpe_contact_to_form(array $c)
{
    $name = trim(isset($c['name']) ? $c['name'] : '');
    $parts = preg_split('/\s+/', $name, 2);
    $street = isset($c['street']) ? (string) $c['street'] : '';
    $addr = array_map('trim', explode(',', $street, 2));
    return [
        'First Name'    => isset($parts[0]) ? $parts[0] : '',
        'Last Name'     => isset($parts[1]) ? $parts[1] : '',
        'Company Name'  => isset($c['org']) ? (string) $c['org'] : '',
        'Email Address' => isset($c['email']) ? (string) $c['email'] : '',
        'Address 1'     => isset($addr[0]) ? $addr[0] : '',
        'Address 2'     => isset($addr[1]) ? $addr[1] : '',
        'City'          => isset($c['city']) ? (string) $c['city'] : '',
        'State'         => isset($c['state']) ? (string) $c['state'] : '',
        'Postcode'      => isset($c['postcode']) ? (string) $c['postcode'] : '',
        'Country'       => isset($c['country']) ? (string) $c['country'] : '',
        'Phone Number'  => isset($c['phone']) ? (string) $c['phone'] : '',
    ];
}

function rzpe_nameservers_from_params(array $params)
{
    $ns = [];
    for ($i = 1; $i <= 5; $i++) {
        $h = isset($params['ns' . $i]) ? strtolower(trim($params['ns' . $i])) : '';
        if ($h !== '') {
            $ns[] = rtrim($h, '.');
        }
    }
    return $ns;
}

/** Keeps glue IPs already stored for hosts inside the domain when only hostnames are sent. */
function rzpe_merge_glue(array $hosts, array $current)
{
    $ips = [];
    foreach ($current as $n) {
        $ips[strtolower($n['host'])] = $n;
    }
    $out = [];
    foreach ($hosts as $h) {
        $h = strtolower($h);
        if (isset($ips[$h]) && (!empty($ips[$h]['ipv4']) || !empty($ips[$h]['ipv6']))) {
            $out[] = ['host' => $h, 'ipv4' => (string) $ips[$h]['ipv4'], 'ipv6' => (string) $ips[$h]['ipv6']];
        } else {
            $out[] = ['host' => $h];
        }
    }
    return $out;
}

function rzpe_set_lock(RzpeApi $api, $domain, $locked)
{
    $api->call('PUT', '/domains/' . rawurlencode($domain) . '/locks', ['transfer_lock' => (bool) $locked]);
}

/* -------------------------------------------------------------------------
 * Core registrar functions
 * ---------------------------------------------------------------------- */

function rzpe_RegisterDomain($params)
{
    try {
        $api = rzpe_api($params);
        $domain = rzpe_domain($params);
        $privacy = !empty($params['PrivacyDefault']) || !empty($params['idprotection']);

        $contact = $api->call('POST', '/contacts', rzpe_contact_from_params($params, '', !$privacy));
        $handle = $contact['handle'];

        $adminHandle = null;
        if (!empty($params['adminfirstname']) && !empty($params['adminemail'])
            && strtolower($params['adminemail']) !== strtolower($params['email'])) {
            $admin = $api->call('POST', '/contacts', rzpe_contact_from_params($params, 'admin', !$privacy));
            $adminHandle = $admin['handle'];
        }

        $api->call('POST', '/domains', [
            'name'        => $domain,
            'years'       => (int) $params['regperiod'],
            'registrant'  => $handle,
            'admin'       => $adminHandle,
            'tech'        => $adminHandle,
            'nameservers' => rzpe_nameservers_from_params($params),
        ]);

        if (!empty($params['LockOnRegister'])) {
            try {
                rzpe_set_lock($api, $domain, true);
            } catch (\Exception $e) {
                // registration succeeded, lock is optional
            }
        }
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_TransferDomain($params)
{
    try {
        $api = rzpe_api($params);
        $domain = rzpe_domain($params);
        $epp = isset($params['eppcode']) ? trim($params['eppcode']) : (isset($params['transfersecret']) ? trim($params['transfersecret']) : '');
        if ($epp === '') {
            return ['error' => 'Auth code (EPP code) is required for .rz.pe transfers'];
        }
        $api->call('POST', '/transfers', ['name' => $domain, 'auth_code' => $epp]);

        // move the registrant to a contact owned by this reseller
        try {
            $privacy = !empty($params['PrivacyDefault']) || !empty($params['idprotection']);
            $contact = $api->call('POST', '/contacts', rzpe_contact_from_params($params, '', !$privacy));
            $api->call('PUT', '/domains/' . rawurlencode($domain) . '/contacts', ['registrant' => $contact['handle']]);
            if (!empty($params['LockOnRegister'])) {
                rzpe_set_lock($api, $domain, true);
            }
        } catch (\Exception $e) {
            // transfer itself succeeded
        }
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_RenewDomain($params)
{
    try {
        rzpe_api($params)->call('POST', '/domains/' . rawurlencode(rzpe_domain($params)) . '/renew', ['years' => (int) $params['regperiod']]);
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_GetNameservers($params)
{
    try {
        $d = rzpe_api($params)->call('GET', '/domains/' . rawurlencode(rzpe_domain($params)));
        $out = [];
        $i = 1;
        foreach ($d['nameservers'] as $n) {
            if ($i > 5) {
                break;
            }
            $out['ns' . $i++] = $n['host'];
        }
        return $out;
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_SaveNameservers($params)
{
    try {
        $api = rzpe_api($params);
        $domain = rzpe_domain($params);
        $hosts = rzpe_nameservers_from_params($params);
        if (count($hosts) < 2) {
            return ['error' => 'Enter at least 2 nameservers'];
        }
        $current = $api->call('GET', '/domains/' . rawurlencode($domain));
        $api->call('PUT', '/domains/' . rawurlencode($domain) . '/nameservers', ['nameservers' => rzpe_merge_glue($hosts, $current['nameservers'])]);
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_GetRegistrarLock($params)
{
    try {
        $d = rzpe_api($params)->call('GET', '/domains/' . rawurlencode(rzpe_domain($params)));
        return !empty($d['locks']['transfer_lock']) ? 'locked' : 'unlocked';
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_SaveRegistrarLock($params)
{
    try {
        rzpe_set_lock(rzpe_api($params), rzpe_domain($params), $params['lockenabled'] === 'locked');
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_GetEPPCode($params)
{
    try {
        $api = rzpe_api($params);
        $domain = rzpe_domain($params);
        $d = $api->call('GET', '/domains/' . rawurlencode($domain));
        return ['eppcode' => $d['auth_code']];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_GetContactDetails($params)
{
    try {
        $api = rzpe_api($params);
        $d = $api->call('GET', '/domains/' . rawurlencode(rzpe_domain($params)));
        $handles = $d['contacts'];
        $cache = [];
        $get = function ($h) use ($api, &$cache) {
            if (!$h) {
                return null;
            }
            if (!isset($cache[$h])) {
                try {
                    $cache[$h] = rzpe_contact_to_form($api->call('GET', '/contacts/' . rawurlencode($h)));
                } catch (\Exception $e) {
                    $cache[$h] = null; // contact belongs to the previous reseller
                }
            }
            return $cache[$h];
        };
        $reg = $get($handles['registrant']);
        if ($reg === null) {
            $reg = rzpe_contact_to_form([]);
        }
        $adm = $get($handles['admin']);
        $tec = $get($handles['tech']);
        return [
            'Registrant' => $reg,
            'Admin'      => $adm !== null ? $adm : $reg,
            'Technical'  => $tec !== null ? $tec : $reg,
        ];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_SaveContactDetails($params)
{
    try {
        $api = rzpe_api($params);
        $domain = rzpe_domain($params);
        $d = $api->call('GET', '/domains/' . rawurlencode($domain));
        $cd = $params['contactdetails'];
        $handles = $d['contacts'];

        // keep the current privacy choice of the registrant
        $disclose = false;
        try {
            $cur = $api->call('GET', '/contacts/' . rawurlencode($handles['registrant']));
            $disclose = !empty($cur['disclose']);
        } catch (\Exception $e) {
            $cur = null;
        }

        $save = function ($role, $handle) use ($api, $cd, $disclose) {
            if (empty($cd[$role])) {
                return $handle;
            }
            $payload = rzpe_contact_from_form($cd[$role], $disclose);
            if ($handle) {
                try {
                    $api->call('PUT', '/contacts/' . rawurlencode($handle), $payload);
                    return $handle;
                } catch (RzpeApiException $e) {
                    if ($e->getHttpCode() !== 404) {
                        throw $e;
                    }
                }
            }
            $c = $api->call('POST', '/contacts', $payload);
            return $c['handle'];
        };

        $reg = $save('Registrant', $cur ? $handles['registrant'] : null);
        $same = function ($role) use ($cd) {
            return empty($cd[$role]) || $cd[$role] == $cd['Registrant'];
        };
        $adm = $same('Admin') ? null : $save('Admin', $handles['admin'] && $handles['admin'] !== $handles['registrant'] ? $handles['admin'] : null);
        $tec = $same('Technical') ? null : $save('Technical', $handles['tech'] && $handles['tech'] !== $handles['registrant'] ? $handles['tech'] : null);

        $api->call('PUT', '/domains/' . rawurlencode($domain) . '/contacts', [
            'registrant' => $reg, 'admin' => $adm, 'tech' => $tec, 'billing' => null,
        ]);
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_IDProtectToggle($params)
{
    try {
        $api = rzpe_api($params);
        $d = $api->call('GET', '/domains/' . rawurlencode(rzpe_domain($params)));
        $h = $d['contacts']['registrant'];
        $c = $api->call('GET', '/contacts/' . rawurlencode($h));
        $c['disclose'] = empty($params['protectenable']);
        $api->call('PUT', '/contacts/' . rawurlencode($h), [
            'name' => $c['name'], 'org' => $c['org'], 'email' => $c['email'], 'phone' => $c['phone'], 'street' => $c['street'],
            'city' => $c['city'], 'state' => $c['state'], 'postcode' => $c['postcode'], 'country' => $c['country'], 'disclose' => $c['disclose'],
        ]);
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_RequestDelete($params)
{
    try {
        rzpe_api($params)->call('DELETE', '/domains/' . rawurlencode(rzpe_domain($params)));
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

/* -------------------------------------------------------------------------
 * Private nameservers (glue). A host must be one of the domain's nameservers.
 * ---------------------------------------------------------------------- */

function rzpe_glue_update(array $params, $host, $ip, $mode)
{
    $api = rzpe_api($params);
    $domain = rzpe_domain($params);
    $host = strtolower(rtrim(trim($host), '.'));
    if (strpos($host, '.') === false) {
        $host .= '.' . $domain;
    }
    if (substr($host, -strlen('.' . $domain)) !== '.' . $domain) {
        throw new \Exception('Private nameservers must be inside ' . $domain . ', for example ns1.' . $domain);
    }
    $d = $api->call('GET', '/domains/' . rawurlencode($domain));
    $list = [];
    $found = false;
    foreach ($d['nameservers'] as $n) {
        $row = ['host' => $n['host'], 'ipv4' => (string) $n['ipv4'], 'ipv6' => (string) $n['ipv6']];
        if (strtolower($n['host']) === $host) {
            $found = true;
            if ($mode === 'delete') {
                continue;
            }
            $v6 = strpos($ip, ':') !== false;
            $row[$v6 ? 'ipv6' : 'ipv4'] = $ip;
        }
        $list[] = $row;
    }
    if ($mode === 'register' && !$found) {
        $v6 = strpos($ip, ':') !== false;
        $list[] = ['host' => $host, 'ipv4' => $v6 ? '' : $ip, 'ipv6' => $v6 ? $ip : ''];
    } elseif (!$found) {
        throw new \Exception($host . ' is not a nameserver of ' . $domain);
    }
    if (count($list) < 2) {
        throw new \Exception('A domain needs at least 2 nameservers. Add another before removing this one.');
    }
    $api->call('PUT', '/domains/' . rawurlencode($domain) . '/nameservers', ['nameservers' => $list]);
}

function rzpe_RegisterNameserver($params)
{
    try {
        rzpe_glue_update($params, $params['nameserver'], trim($params['ipaddress']), 'register');
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_ModifyNameserver($params)
{
    try {
        rzpe_glue_update($params, $params['nameserver'], trim($params['newipaddress']), 'modify');
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_DeleteNameserver($params)
{
    try {
        rzpe_glue_update($params, $params['nameserver'], '', 'delete');
        return ['success' => true];
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

/* -------------------------------------------------------------------------
 * Domain sync cron
 * ---------------------------------------------------------------------- */

function rzpe_Sync($params)
{
    try {
        $d = rzpe_api($params)->call('GET', '/domains/' . rawurlencode(rzpe_domain($params)));
        $exp = strtotime($d['expires_at']);
        return [
            'expirydate'      => date('Y-m-d', $exp),
            'active'          => $d['state'] === 'active',
            'expired'         => $d['state'] === 'expired',
            'cancelled'       => in_array($d['state'], ['redemption', 'pending_delete'], true),
            'transferredAway' => false,
        ];
    } catch (RzpeApiException $e) {
        if ($e->getHttpCode() === 404) {
            return ['transferredAway' => true];
        }
        return rzpe_error($e);
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

function rzpe_TransferSync($params)
{
    try {
        $d = rzpe_api($params)->call('GET', '/domains/' . rawurlencode(rzpe_domain($params)));
        return ['completed' => true, 'expirydate' => date('Y-m-d', strtotime($d['expires_at']))];
    } catch (RzpeApiException $e) {
        if ($e->getHttpCode() === 404) {
            return ['completed' => false];
        }
        return rzpe_error($e);
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
}

/* -------------------------------------------------------------------------
 * Admin area extras
 * ---------------------------------------------------------------------- */

function rzpe_AdminCustomButtonArray()
{
    return [
        'Sync from registry' => 'AdminSync',
    ];
}

function rzpe_AdminSync($params)
{
    $r = rzpe_Sync($params);
    if (!empty($r['error'])) {
        return $r;
    }
    if (!empty($r['transferredAway'])) {
        return ['error' => 'This domain is not in your rz.pe account any more'];
    }
    $status = !empty($r['cancelled']) ? 'Cancelled' : (!empty($r['expired']) ? 'Expired' : 'Active');
    try {
        \WHMCS\Database\Capsule::table('tbldomains')->where('id', (int) $params['domainid'])->update([
            'expirydate' => $r['expirydate'],
            'status'     => $status,
        ]);
    } catch (\Exception $e) {
        return rzpe_error($e);
    }
    return ['success' => true];
}
