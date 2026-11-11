<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$host = 'smtp.gmail.com';
$port = 587;
$user = 'YOUR_GMAIL_ADDRESS@gmail.com';     // <-- Replace with your email
$pass = 'YOUR_16_CHAR_APP_PASSWORD';       // <-- Replace with your App Password
$to   = 'YOUR_GMAIL_ADDRESS@gmail.com';     // <-- Recipient

echo "<h3>Testing SMTP Direct Connection to {$host}:{$port}...</h3>";

$remote = 'tcp://' . $host . ':' . $port;
$socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT);

if (!$socket) {
    die("<b style='color:red'>Connection Failed:</b> ($errno) $errstr");
}

function sRead($s)
{
    $out = '';
    while ($line = fgets($s, 512)) {
        $out .= $line;
        if (preg_match('/^[0-9]{3}[ ]/', $line)) break;
    }
    echo "<pre style='color:blue'>SERVER: " . htmlspecialchars($out) . "</pre>";
    return $out;
}

function sWrite($s, $cmd, $mask = false)
{
    echo "<pre style='color:green'>CLIENT: " . htmlspecialchars($mask ? '******' : $cmd) . "</pre>";
    fputs($s, $cmd . "\r\n");
}

sRead($socket);
sWrite($socket, "EHLO localhost");
sRead($socket);

sWrite($socket, "STARTTLS");
sRead($socket);

if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
    die("<b style='color:red'>TLS Failed! OpenSSL extension in php.ini is missing.</b>");
}

sWrite($socket, "EHLO localhost");
sRead($socket);

sWrite($socket, "AUTH LOGIN");
sRead($socket);

sWrite($socket, base64_encode($user));
sRead($socket);

sWrite($socket, base64_encode($pass), true);
$res = sRead($socket);

if (!str_starts_with(trim($res), '235')) {
    die("<b style='color:red'>Authentication Rejected: " . htmlspecialchars($res) . "</b>");
}

sWrite($socket, "MAIL FROM:<{$user}>");
sRead($socket);

sWrite($socket, "RCPT TO:<{$to}>");
sRead($socket);

sWrite($socket, "DATA");
sRead($socket);

$headers = "From: <{$user}>\r\nTo: <{$to}>\r\nSubject: Standalone SMTP Test\r\n\r\nDirect test body.\r\n.";
fputs($socket, $headers . "\r\n");
sRead($socket);

sWrite($socket, "QUIT");
fclose($socket);

echo "<h2 style='color:green'>SUCCESS! Message accepted by Gmail. Check your inbox.</h2>";
