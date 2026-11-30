<?php

namespace app\service;

use think\facade\Db;

/**
 * 通知服务：SMTP 邮件 + 企业微信群机器人
 * 发送失败只记录日志，不阻塞业务流程
 */
class Notify
{
    /** SMTP 会话记录（出错时附带，便于排查） */
    private static array $dialogue = [];

    /** 新评论通知 */
    public static function comment(array $comment, string $contentTitle): void
    {
        $domain  = site('site.domain', (string)request()->host());
        $row     = \think\facade\Db::name('contents')->where('id', (int)$comment['content_id'])->field('id,slug')->find();
        $url     = 'https://' . $domain . content_url($row ?: ['id' => (int)$comment['content_id']]);
        $subject = '新评论：' . mb_substr($contentTitle !== '' ? $contentTitle : '一条内容', 0, 30, 'UTF-8');

        $body = '<p><b>' . htmlspecialchars($comment['nickname'], ENT_QUOTES, 'UTF-8') . '</b> 评论了《'
            . htmlspecialchars($contentTitle, ENT_QUOTES, 'UTF-8') . '》</p>'
            . '<p style="color:#3b4351">' . nl2br(htmlspecialchars(mb_substr($comment['content'], 0, 300, 'UTF-8'), ENT_QUOTES, 'UTF-8')) . '</p>'
            . '<p><a href="' . $url . '">查看内容</a> · <a href="https://' . $domain . '/admin/comments">去审核</a></p>';

        self::dispatch($subject, $body, $contentTitle, $comment['nickname'], $comment['content'], $url);
    }

    /** 发送验证码 */
    public static function sendCode(string $email, string $code, string $purpose = 'register'): array
    {
        if (site('mail.enabled', '0') !== '1' || site('mail.host', '') === '') {
            return ['ok' => false, 'message' => '站点未配置邮件服务，暂时无法发送验证码'];
        }

        $site  = site('site.name', 'Finally');
        $title = $purpose === 'reset' ? '重置密码' : '注册';
        $subject = '【' . $site . '】' . $title . '验证码';
        $body    = '<p>你正在' . $title . ' ' . htmlspecialchars($site, ENT_QUOTES, 'UTF-8') . ' 账号，验证码为：</p>'
            . '<p style="font-size:24px;letter-spacing:6px;font-weight:600;color:#3366ff">' . $code . '</p>'
            . '<p style="color:#97a3b6">验证码 10 分钟内有效，请勿转告他人。</p>';

        return self::mail($email, $subject, $body);
    }

    /** 测试邮件通道 */
    public static function testMail(): array
    {
        $subject = '测试通知 · ' . site('site.name', 'Finally');
        $body    = '<p>这是一封来自后台「站点设置」的测试邮件，收到即表示 SMTP 配置可用。</p>'
            . '<p style="color:#97a3b6">发送时间：' . date('Y-m-d H:i:s') . '</p>';

        return self::mail((string)site('mail.to', ''), $subject, $body);
    }

    /** 测试企业微信通道 */
    public static function testWechat(): array
    {
        return self::wechat('【测试通知】' . site('site.name', 'Finally') . ' 通知通道正常 ' . date('H:i'));
    }

    /** 同时测试两个通道 */
    public static function test(): array
    {
        return ['mail' => self::testMail(), 'wechat' => self::testWechat()];
    }

    /** 同时投递邮件与微信 */
    private static function dispatch(string $subject, string $html, string $title, string $nickname, string $content, string $url): void
    {
        if (site('mail.enabled', '0') === '1' && site('mail.host', '') !== '') {
            self::mail((string)site('mail.to', site('mail.user', '')), $subject, $html);
        }

        if (site('wechat.enabled', '0') === '1' && site('wechat.webhook', '') !== '') {
            $text = '【新评论】' . $nickname . "\n"
                . '内容：' . mb_substr($title, 0, 30, 'UTF-8') . "\n"
                . mb_substr($content, 0, 100, 'UTF-8') . "\n"
                . $url;
            self::wechat($text);
        }
    }

    /** 发送邮件，返回 [ok, message] */
    public static function mail(string $to, string $subject, string $html): array
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return self::fail('mail', $to, $subject, '收件邮箱未配置或不合法');
        }

        $host = (string)site('mail.host', '');
        $port = (int)site('mail.port', '465');
        $user = (string)site('mail.user', '');
        $pass = (string)site('mail.pass', '');
        $from = (string)site('mail.from', 'Finally <no-reply@' . site('site.domain', 'localhost') . '>');

        if ($host === '' || $user === '') {
            return self::fail('mail', $to, $subject, 'SMTP 未配置');
        }

        if (preg_match('~<([^>]+)>~', $from, $m)) {
            $fromMail = $m[1];
            $fromName = trim(str_replace($m[0], '', $from));
        } else {
            $fromMail = $from;
            $fromName = site('site.name', 'Finally');
        }

        self::$dialogue = [];

        $secure = $port === 465 ? 'ssl' : 'tcp';
        $errno  = 0;
        $errstr = '';
        $target = $secure . '://' . $host . ':' . $port;

        $socket = @stream_socket_client(
            $target,
            $errno,
            $errstr,
            15,
            STREAM_CLIENT_CONNECT
        );

        if (!$socket) {
            return self::fail('mail', $to, $subject, '连接 ' . $host . ':' . $port . ' 失败（' . ($errstr !== '' ? $errstr : '超时或被防火墙拦截') . '）', $errno);
        }

        stream_set_timeout($socket, 15);

        try {
            self::expect($socket, 220);

            $hostname = parse_url('http://' . site('site.domain', 'localhost'), PHP_URL_HOST) ?: 'localhost';

            // 记录 EHLO 能力，决定是否 STARTTLS
            $ehlo = self::cmd($socket, 'EHLO ' . $hostname, 250);

            if ($port !== 465 && stripos($ehlo, 'STARTTLS') !== false) {
                self::cmd($socket, 'STARTTLS', 220);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('STARTTLS 加密失败');
                }
                self::cmd($socket, 'EHLO ' . $hostname, 250);
            }

            self::cmd($socket, 'AUTH LOGIN', 334);
            self::cmd($socket, base64_encode($user), 334);
            self::cmd($socket, base64_encode($pass), 235);

            self::cmd($socket, 'MAIL FROM:<' . $fromMail . '>', 250);
            self::cmd($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            self::cmd($socket, 'DATA', 354);

            $headers = [
                'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromMail . '>',
                'To: <' . $to . '>',
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'Date: ' . date('r'),
                'Message-ID: <' . uniqid('', true) . '@' . (parse_url('http://' . site('site.domain', 'localhost'), PHP_URL_HOST) ?: 'localhost') . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
                'X-Mailer: Finally-Blog',
            ];

            $body = chunk_split(base64_encode(
                '<div style="font-family:-apple-system,\'PingFang SC\',sans-serif;font-size:14px;line-height:1.8;color:#3b4351">'
                . $html . '</div>'
            ));

            // DATA 结束符必须是单独一行的 . 且以 CRLF 结束
            $payload = implode("\r\n", $headers) . "\r\n\r\n" . rtrim($body, "\r\n") . "\r\n.\r\n";
            fwrite($socket, $payload);
            self::expect($socket, 250);
            self::cmd($socket, 'QUIT', 221);

            fclose($socket);
            self::log('mail', $to, $subject, '发送成功', 1);

            return ['ok' => true, 'message' => '邮件已发送'];
        } catch (\Throwable $e) {
            @fclose($socket);
            return self::fail('mail', $to, $subject, $e->getMessage());
        }
    }

    /** 企业微信群机器人 */
    public static function wechat(string $content): array
    {
        $webhook = (string)site('wechat.webhook', '');
        if (!preg_match('~^https://qyapi\.weixin\.qq\.com/~', $webhook)) {
            return self::fail('wechat', 'webhook', $content, 'Webhook 地址未配置或不合法');
        }

        $payload = json_encode([
            'msgtype' => 'text',
            'text'    => ['content' => mb_substr($content, 0, 1800, 'UTF-8')],
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init($webhook);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $result = curl_exec($ch);
        curl_close($ch);

        $data = json_decode((string)$result, true);
        if (is_array($data) && ($data['errcode'] ?? -1) === 0) {
            self::log('wechat', 'webhook', mb_substr($content, 0, 200, 'UTF-8'), '发送成功', 1);
            return ['ok' => true, 'message' => '微信通知已发送'];
        }

        return self::fail('wechat', 'webhook', $content, '微信返回：' . mb_substr((string)$result, 0, 200, 'UTF-8'));
    }

    private static function cmd($socket, string $command, $expect): string
    {
        $safe = preg_match('~^(AUTH|.*[A-Za-z0-9+/=]{20,}$)~', $command) ? substr($command, 0, 12) . '...' : $command;
        self::remember('> ' . $safe);
        fwrite($socket, $command . "\r\n");
        return self::expect($socket, $expect);
    }

    private static function remember(string $line): void
    {
        self::$dialogue[] = $line;
        if (count(self::$dialogue) > 12) {
            array_shift(self::$dialogue);
        }
    }

    private static function expect($socket, $codes): string
    {
        $codes = (array)$codes;
        $line  = '';

        while (true) {
            $buffer = fgets($socket, 515);
            if ($buffer === false) {
                $meta   = stream_get_meta_data($socket);
                $reason = !empty($meta['timed_out']) ? '读取响应超时' : '服务器关闭了连接';
                throw new \RuntimeException($reason . '｜' . implode(' ', array_slice(self::$dialogue, -4)));
            }
            $line = $buffer;
            if (isset($buffer[3]) && $buffer[3] === ' ') {
                break;
            }
        }

        self::remember('< ' . rtrim($line));

        $code = (int)substr(trim($line), 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new \RuntimeException('SMTP 返回 ' . trim($line));
        }
        return $line;
    }

    private static function fail(string $channel, string $target, string $title, string $error, int $code = 0): array
    {
        self::log($channel, $target, $title, $error, 0);
        return ['ok' => false, 'message' => $error];
    }

    private static function log(string $channel, string $target, string $title, string $error, int $status): void
    {
        try {
            Db::name('notify_logs')->insert([
                'channel'     => $channel,
                'target'      => mb_substr($target, 0, 200, 'UTF-8'),
                'title'       => mb_substr($title, 0, 200, 'UTF-8'),
                'content'     => mb_substr($error, 0, 500, 'UTF-8'),
                'status'      => $status,
                'error'       => $status === 1 ? '' : mb_substr($error, 0, 500, 'UTF-8'),
                'create_time' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // 忽略日志写入失败
        }
    }
}
