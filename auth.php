<?php

declare(strict_types=1);

require_once 'srp.php';

// =====================================================================
// ENDPOINTS DEFINITION
// =====================================================================
const ENDPOINTS = [
    "AUTH" => [
        "BASE" => "https://idmsa.apple.com/appleauth/auth",
        "PATH" => [
            "SIGNIN" => [
                "INIT" => "/signin/init",
                "COMPLETE" => "/signin/complete",
            ]
        ]
    ]
];

// =====================================================================
// CORE CRYPTO & SESSION MANAGEMENT
// =====================================================================
class iCloudCrypto {
    private $username;
    private $password;
    private $srp;
    private $srp_client;

    public function __construct(string $username, string $password) {
        $this->username = $username;
        $this->password = $password;
        
        // Initialize SRP with GSA mode and SHA256
        $this->srp = new Srp(Mode::GSA, Hash::SHA256, 2048);
        $this->srp_client = $this->srp->new_client(
            $username,  // Identity as string (will be converted to bytes)
            ""          // Empty password for initial phase
        );
    }

    /**
     * Get client ephemeral public key (A) in base64
     */
    public function get_client_ephemeral(): string {
        $A = $this->srp_client->get_public_A();
        if ($A === null) {
            throw new RuntimeException("Client public key not initialized");
        }
        $A_bytes = bytes_from_bigint($A);
        return base64_encode($A_bytes);
    }

    /**
     * Derive password using PBKDF2
     */
    public function derive_password(string $protocol, string $salt, int $iterations): string {
        // Hash the password
        $pass_hash = hash_func(Hash::SHA256, $this->password);
        
        // For s2k_fo protocol, convert to hex string then encode
        if ($protocol === "s2k_fo") {
            $pass_hash = to_hex($pass_hash);
        }
        
        // Ensure pass_hash is binary
        if (is_string($pass_hash) && strlen($pass_hash) > 32) {
            // It's a hex string, convert back to binary
            $pass_hash = hex2bin($pass_hash);
        }
        
        // Decode salt from base64
        $salt_bytes = base64_decode($salt, true);
        if ($salt_bytes === false) {
            throw new InvalidArgumentException("Invalid base64 salt");
        }
        
        // Derive key using PBKDF2-SHA256
        $derived = hash_pbkdf2(
            'sha256',
            $pass_hash,
            $salt_bytes,
            $iterations,
            32,  // 256 bits
            true  // Binary output
        );
        
        return $derived;
    }

    /**
     * Generate SRP proof values M1 and M2
     */
    public function get_proof_values(
        string $derived_password,
        string $server_public_value,
        string $salt
    ): array {
        $salt_bytes = base64_decode($salt, true);
        if ($salt_bytes === false) {
            throw new InvalidArgumentException("Invalid base64 salt");
        }
        
        $server_public_value_bytes = base64_decode($server_public_value, true);
        if ($server_public_value_bytes === false) {
            throw new InvalidArgumentException("Invalid base64 server public value");
        }
        
        // Update the client's password for proof generation
        // Note: In the actual SRP flow, this would be the derived password
        $this->srp_client->set_p($derived_password);
        
        // Generate M1 (client proof)
        $m1_hex = $this->srp_client->generate($salt_bytes, $server_public_value_bytes);
        $M1 = hex2bin($m1_hex);
        
        // Generate M2 (server verification proof)
        $M2 = $this->srp_client->generate_m2();
        
        return [
            base64_encode($M1),
            base64_encode($M2)
        ];
    }
}

class SessionManager {
    private $username;
    private $password;
    private $headers;
    private $session;

    public function __construct(string $username, string $password) {
        $this->username = $username;
        $this->password = $password;
        
        // Widget and frame IDs for Apple authentication
        $widget_key = "d39ba9916b7251055b22c7f910e2ea796ee65e98b2ddecea8f5dde8d9d1a815d";
        $frame_id = "97f5d85b-4f20-4d80-93ec-02d66dfa4bd1";
        
        // Build HTTP headers
        $this->headers = [
            "Accept" => "application/json, text/javascript, */*; q=0.01",
            "Accept-Language" => "en-US,en;q=0.9",
            "Content-Type" => "application/json",
            "Connection" => "keep-alive",
            "Host" => "idmsa.apple.com",
            "Origin" => "https://idmsa.apple.com",
            "Referer" => "https://idmsa.apple.com/",
            "User-Agent" => "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/148.0.0.0 Safari/537.36",
            "X-Requested-With" => "XMLHttpRequest",
            "X-Apple-Widget-Key" => $widget_key,
            "X-Apple-Domain-Id" => "3",
            "X-Apple-Frame-Id" => $frame_id,
            "X-Apple-Locale" => "en_US",
            "X-Apple-OAuth-Client-Id" => $widget_key,
            "X-Apple-OAuth-Client-Type" => "firstPartyAuth",
            "X-Apple-OAuth-Redirect-URI" => "https://www.icloud.com",
            "X-Apple-OAuth-Require-Grant-Code" => "true",
            "X-Apple-OAuth-Response-Mode" => "web_message",
            "X-Apple-OAuth-Response-Type" => "code",
            "X-Apple-OAuth-State" => $frame_id,
            "X-Apple-Privacy-Consent" => "true",
            "X-Apple-Privacy-Consent-Accepted" => "true",
            "X-Apple-I-FD-Client-Info" => '{"U":"Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/148.0.0.0 Safari/537.36","L":"en","Z":"GMT+01:00","V":"1.1","F":"Fla44j1e3NlY5BNlY5BSmHACVZXnNAAApvS_FWvSFSf_i.uJtHoqvynx9MsFyxY25CCq5264_DK1c5vnEpHjpSjXGWY5BNlYJNNlY5QB4bVNjMk.0k9"}'
        ];
        
        // Initialize session with cookie jar
        $this->session = null;
    }

    /**
     * Make HTTP POST request
     */
    private function post(string $url, array $payload, array $params = []): array {
        // Build query string if params provided
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }
        
        $ch = curl_init();
        
        // Convert headers to curl format
        $curl_headers = [];
        foreach ($this->headers as $key => $value) {
            $curl_headers[] = "{$key}: {$value}";
        }
        
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $curl_headers,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HEADER => true,  // Include headers in response
        ];
        
        curl_setopt_array($ch, $options);
        
        $response = curl_exec($ch);
        $info = curl_getinfo($ch);
        $errno = curl_errno($ch);
        
        curl_close($ch);
        
        if ($errno !== 0) {
            throw new RuntimeException("cURL error: {$errno}");
        }
        
        // Parse response
        $header_size = $info['header_size'];
        $headers_text = substr($response, 0, $header_size);
        $body = substr($response, $header_size);
        
        // Parse response headers
        $response_headers = [];
        $header_lines = explode("\r\n", $headers_text);
        foreach ($header_lines as $line) {
            if (strpos($line, ':') !== false) {
                list($key, $value) = explode(':', $line, 2);
                $response_headers[trim($key)] = trim($value);
            }
        }
        
        return [
            'status_code' => $info['http_code'],
            'headers' => $response_headers,
            'body' => $body
        ];
    }

    /**
     * Perform iCloud SRP authentication
     */
    public function authenticate(): void {
        try {
            $crypto = new iCloudCrypto($this->username, $this->password);

            // ============================================================
            // Phase 1: Initialize Authorization
            // ============================================================
            $init_url = ENDPOINTS["AUTH"]["BASE"] . ENDPOINTS["AUTH"]["PATH"]["SIGNIN"]["INIT"];
            $init_payload = [
                "a" => $crypto->get_client_ephemeral(),
                "accountName" => $this->username,
                "protocols" => ["s2k", "s2k_fo"],
            ];

            $init_response = $this->post($init_url, $init_payload);
            
            if ($init_response['status_code'] !== 200) {
                echo json_encode([
                    "success" => false,
                    "error" => "Init phase failed with status code " . $init_response['status_code'],
                    "details" => $init_response['body']
                ]);
                return;
            }

            $init_data = json_decode($init_response['body'], true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                echo json_encode([
                    "success" => false,
                    "error" => "Failed to parse init response JSON",
                    "details" => json_last_error_msg()
                ]);
                return;
            }

            // ============================================================
            // Phase 2: Compute Proofs
            // ============================================================
            $derived_password = $crypto->derive_password(
                $init_data["protocol"] ?? "s2k",
                $init_data["salt"] ?? "",
                $init_data["iteration"] ?? 1000
            );

            list($m1_proof, $m2_proof) = $crypto->get_proof_values(
                $derived_password,
                $init_data["b"] ?? "",
                $init_data["salt"] ?? ""
            );

            // ============================================================
            // Phase 3: Complete Authorization
            // ============================================================
            $complete_url = ENDPOINTS["AUTH"]["BASE"] . ENDPOINTS["AUTH"]["PATH"]["SIGNIN"]["COMPLETE"];
            $complete_payload = [
                "accountName" => $this->username,
                "trustTokens" => [],
                "rememberMe" => true,
                "m1" => $m1_proof,
                "m2" => $m2_proof,
                "c" => $init_data["c"] ?? "",
            ];

            $response = $this->post(
                $complete_url,
                $complete_payload,
                ["isRememberMeEnabled" => "true"]
            );

            // ============================================================
            // Package output for consumption
            // ============================================================
            $output = [
                "success" => in_array($response['status_code'], [200, 409]),
                "status_code" => $response['status_code'],
                "session_token" => $response['headers']['X-Apple-Session-Token'] ?? null,
                "session_token_repair" => $response['headers']['X-Apple-Repair-Session-Token'] ?? null
            ];
            
            echo json_encode($output);

        } catch (Exception $e) {
            echo json_encode([
                "success" => false,
                "error" => "An unexpected runtime exception occurred",
                "details" => $e->getMessage(),
                "trace" => $e->getTraceAsString()
            ]);
        }
    }
}

// =====================================================================
// MAIN EXECUTION
// =====================================================================
