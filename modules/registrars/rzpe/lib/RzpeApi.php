<?php

namespace WHMCS\Module\Registrar\Rzpe;

class RzpeApiException extends \Exception
{
    private $httpCode;
    private $slug;

    public function __construct($message, $httpCode = 0, $slug = '')
    {
        parent::__construct($message);
        $this->httpCode = (int) $httpCode;
        $this->slug = (string) $slug;
    }

    public function getHttpCode()
    {
        return $this->httpCode;
    }

    public function getSlug()
    {
        return $this->slug;
    }
}

/**
 * Small client for the rz.pe Reseller API (https://api.rz.pe/).
 * Every call is written to the WHMCS module log with the API key masked.
 */
class RzpeApi
{
    private $key;
    private $base;

    public function __construct($key, $base)
    {
        $this->key = (string) $key;
        $this->base = rtrim((string) $base, '/');
    }

    /**
     * @param string     $method GET, POST, PUT, DELETE
     * @param string     $path   for example /domains/acme.rz.pe
     * @param array|null $body   JSON body
     * @return array the "data" part of the response
     * @throws RzpeApiException
     */
    public function call($method, $path, $body = null)
    {
        if ($this->key === '' || strpos($this->key, '.') === false) {
            throw new RzpeApiException('API key is missing or incomplete. Paste the full key (rzk_xxx.secret) in the module settings.');
        }
        if (!function_exists('curl_init')) {
            throw new RzpeApiException('PHP curl extension is required');
        }

        $url = $this->base . $path;
        $ch = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $this->key,
            'Accept: application/json',
            'User-Agent: rzpe-whmcs/1.0',
        ];
        $opts = [
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        $json = null;
        if ($body !== null) {
            $json = json_encode($body);
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = $json;
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);

        $raw = curl_exec($ch);
        $err = $raw === false ? curl_error($ch) : '';
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $this->log($method . ' ' . $path, $json, $raw === false ? $err : $raw, $decoded);

        if ($raw === false) {
            throw new RzpeApiException('Could not connect to the rz.pe API: ' . $err);
        }
        if (!is_array($decoded)) {
            throw new RzpeApiException('Unexpected response from the rz.pe API (HTTP ' . $code . ')', $code);
        }
        if (empty($decoded['success'])) {
            $msg = isset($decoded['error']['message']) ? $decoded['error']['message'] : 'Request failed';
            $slug = isset($decoded['error']['code']) ? $decoded['error']['code'] : '';
            throw new RzpeApiException($msg, $code, $slug);
        }
        return isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : [];
    }

    private function log($action, $request, $response, $processed)
    {
        if (!function_exists('logModuleCall')) {
            return;
        }
        $mask = [$this->key];
        $parts = explode('.', $this->key, 2);
        if (!empty($parts[1])) {
            $mask[] = $parts[1];
        }
        logModuleCall('rzpe', $action, $request, $response, $processed, $mask);
    }
}
