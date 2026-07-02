<?php

namespace GlpiPlugin\Apcon;

/**
 * ApiClient - performs the HTTP call for an endpoint using GLPI's bundled Guzzle,
 * applying the connector's auth. Never throws: returns a normalised result.
 */
class ApiClient
{
    /**
     * @param string $format Expected response format: auto|json|xml.
     * @return array{ok:bool,status:int,body:string,data:?array,error:string,url:string}
     */
    public static function call(Connector $conn, string $method, string $url, ?string $body, string $format = 'auto'): array
    {
        $res = ['ok' => false, 'status' => 0, 'body' => '', 'data' => null, 'error' => '', 'url' => $url];

        $accept = $format === 'xml'
            ? 'application/xml, text/xml'
            : ($format === 'json' ? 'application/json' : 'application/json, application/xml');
        $headers = [
            'Accept'     => $accept,
            // Some vendor APIs reject the default Guzzle UA — send a browser-like one.
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) APCON/1.0',
        ];
        $options = ['timeout' => 20, 'connect_timeout' => 10, 'http_errors' => false];

        // Auth
        switch ($conn->fields['auth_type'] ?? 'none') {
            case 'apikey':
                $name = trim((string)($conn->fields['auth_param'] ?? ''));
                if ($name !== '') {
                    $headers[$name] = Crypt::decrypt($conn->fields['auth_secret'] ?? '');
                }
                break;
            case 'bearer':
                $headers['Authorization'] = 'Bearer ' . Crypt::decrypt($conn->fields['auth_secret'] ?? '');
                break;
            case 'basic':
                $options['auth'] = [
                    (string)($conn->fields['auth_user'] ?? ''),
                    Crypt::decrypt($conn->fields['auth_pass'] ?? ''),
                ];
                break;
        }

        if ($body !== null && $body !== '' && in_array($method, ['POST', 'PUT'], true)) {
            $ctype = 'application/json';
            if ($format === 'xml' || ($format === 'auto' && substr(ltrim($body), 0, 1) === '<')) {
                $ctype = 'application/xml';
            }
            $headers['Content-Type'] = $ctype;
            $options['body'] = $body;
        }
        $options['headers'] = $headers;

        try {
            $client   = new \GuzzleHttp\Client();
            $response = $client->request($method, $url, $options);
            $res['status'] = $response->getStatusCode();
            $res['body']   = (string)$response->getBody();
            $res['data']   = ResponseParser::parse($res['body'], $format, $response->getHeaderLine('Content-Type'));
            $res['ok']     = ($res['status'] >= 200 && $res['status'] < 300);
            if (!$res['ok']) {
                $res['error'] = 'HTTP ' . $res['status'];
            }
        } catch (\Throwable $e) {
            $res['error'] = $e->getMessage();
        }

        return $res;
    }
}
