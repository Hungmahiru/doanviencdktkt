<?php
require_once __DIR__ . '/../../core/Controller.php';

class MailController extends Controller {
    private const SOCKET_TIMEOUT = 30;

    public function sendEmail($to, $subject, $message) {
        $config = include __DIR__ . '/../../config/email.php';
        $charset = $config['charset'] ?? 'UTF-8';
        $fromEmail = $config['from_email'] ?? '';
        $fromName = $config['from_name'] ?? '';

        $normalizedBody = $this->normalizeLineEndings($message);
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=' . $charset,
            'From: ' . $this->formatAddress($fromEmail, $fromName)
        ];

        $sent = false;
        if (!empty($config['smtp_host'])) {
            $sent = $this->sendViaSmtp($config, $to, $subject, $normalizedBody, $headers, $charset);
        }

        if (!$sent) {
            $sent = $this->sendViaMailFunction($config, $to, $subject, $normalizedBody, $headers);
        }

        $stmt = $this->db->prepare("INSERT INTO email_logs (to_email, subject, message, status, sent_by) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            $to,
            $subject,
            $message,
            $sent ? 'success' : 'failed',
            $_SESSION['admin_id'] ?? null
        ]);

        return $sent;
    }

    public function sendBulkEmail($recipients, $subject, $message) {
        $results = [];
        foreach ($recipients as $recipient) {
            $results[] = [
                'email' => $recipient,
                'status' => $this->sendEmail($recipient, $subject, $message)
            ];
        }
        return $results;
    }

    public function getEmailLogs($limit = 50) {
        $stmt = $this->db->prepare("SELECT * FROM email_logs ORDER BY sent_at DESC LIMIT ?");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }

    private function sendViaMailFunction(array $config, string $to, string $subject, string $body, array $headers): bool {
        if (!empty($config['smtp_host'])) {
            @ini_set('SMTP', $config['smtp_host']);
        }
        if (!empty($config['smtp_port'])) {
            @ini_set('smtp_port', (string)$config['smtp_port']);
        }
        if (!empty($config['from_email'])) {
            @ini_set('sendmail_from', $config['from_email']);
        }

        $headerString = implode("\r\n", $headers) . "\r\n";
        $encodedSubject = $this->encodeHeader($subject, $config['charset'] ?? 'UTF-8');

        return @mail($to, $encodedSubject, $body, $headerString);
    }

    private function sendViaSmtp(array $config, string $to, string $subject, string $body, array $headers, string $charset): bool {
        $host = $config['smtp_host'] ?? '';
        if ($host === '') {
            return false;
        }

        $port = (int)($config['smtp_port'] ?? 587);
        $secure = strtolower($config['smtp_secure'] ?? '');
        $username = $config['smtp_username'] ?? '';
        $password = $config['smtp_password'] ?? '';
        $transport = $secure === 'ssl' ? 'ssl://' : '';

        $socket = @stream_socket_client(
            $transport . $host . ':' . $port,
            $errno,
            $errstr,
            self::SOCKET_TIMEOUT,
            STREAM_CLIENT_CONNECT
        );

        if (!$socket) {
            error_log("SMTP connect failed: {$errstr} ({$errno})");
            return false;
        }

        stream_set_timeout($socket, self::SOCKET_TIMEOUT);
        $serverName = $_SERVER['SERVER_NAME'] ?? 'localhost';

        if (!$this->expectResponse($socket, [220])) {
            fclose($socket);
            return false;
        }

        if (!$this->sendCommand($socket, 'EHLO ' . $serverName, [250])) {
            fclose($socket);
            return false;
        }

        if ($secure === 'tls') {
            if (!$this->sendCommand($socket, 'STARTTLS', [220])) {
                fclose($socket);
                return false;
            }
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                error_log('SMTP STARTTLS negotiation failed.');
                fclose($socket);
                return false;
            }
            if (!$this->sendCommand($socket, 'EHLO ' . $serverName, [250])) {
                fclose($socket);
                return false;
            }
        }

        if ($username !== '' && $password !== '') {
            if (!$this->sendCommand($socket, 'AUTH LOGIN', [334])) {
                fclose($socket);
                return false;
            }
            if (!$this->sendCommand($socket, base64_encode($username), [334])) {
                fclose($socket);
                return false;
            }
            if (!$this->sendCommand($socket, base64_encode($password), [235])) {
                fclose($socket);
                return false;
            }
        }

        $fromEmail = $config['from_email'] ?? $username;
        if ($fromEmail === '') {
            error_log('SMTP mail aborted: missing from_email.');
            fclose($socket);
            return false;
        }

        if (!$this->sendCommand($socket, 'MAIL FROM: <' . $fromEmail . '>', [250])) {
            fclose($socket);
            return false;
        }
        if (!$this->sendCommand($socket, 'RCPT TO: <' . $to . '>', [250, 251])) {
            fclose($socket);
            return false;
        }
        if (!$this->sendCommand($socket, 'DATA', [354])) {
            fclose($socket);
            return false;
        }

        $encodedSubject = $this->encodeHeader($subject, $charset);
        $headerLines = array_merge([
            'Date: ' . date('r'),
            'To: <' . $to . '>',
            'Subject: ' . $encodedSubject
        ], $headers);

        $data = implode("\r\n", $headerLines) . "\r\n\r\n" . $body . "\r\n.";
        if (!@fwrite($socket, $data . "\r\n")) {
            error_log('SMTP write failed during DATA transmission.');
            fclose($socket);
            return false;
        }

        if (!$this->expectResponse($socket, [250])) {
            fclose($socket);
            return false;
        }

        $this->sendCommand($socket, 'QUIT', [221]);
        fclose($socket);
        return true;
    }

    private function sendCommand($socket, string $command, $expectedCodes): bool {
        if (@fwrite($socket, $command . "\r\n") === false) {
            error_log('SMTP write failed: ' . $command);
            return false;
        }
        return $this->expectResponse($socket, (array)$expectedCodes);
    }

    private function expectResponse($socket, array $expectedCodes): bool {
        $response = $this->readResponse($socket);
        if ($response === '') {
            error_log('SMTP empty response.');
            return false;
        }
        foreach ($expectedCodes as $code) {
            if (strpos($response, (string)$code) === 0) {
                return true;
            }
        }
        error_log('SMTP unexpected response: ' . trim($response));
        return false;
    }

    private function readResponse($socket): string {
        $data = '';
        while (($line = fgets($socket, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    }

    private function encodeHeader(string $text, string $charset): string {
        if (function_exists('mb_encode_mimeheader')) {
            return mb_encode_mimeheader($text, $charset, 'B', "\r\n");
        }
        return '=?' . $charset . '?B?' . base64_encode($text) . '?=';
    }

    private function normalizeLineEndings(string $text): string {
        return preg_replace("/(\r\n|\r|\n)/", "\r\n", $text);
    }

    private function formatAddress(string $email, string $name): string {
        $trimmedEmail = trim($email);
        $trimmedName = trim($name);
        if ($trimmedName === '') {
            return '<' . $trimmedEmail . '>';
        }
        $encodedName = $this->encodeHeader($trimmedName, 'UTF-8');
        return $encodedName . ' <' . $trimmedEmail . '>';
    }
}

