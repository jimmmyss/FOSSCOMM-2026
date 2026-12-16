<?php

final class AuditLogger
{
    /**
     * Cloudflare sets CF-Connecting-IP to the original visitor address. The
     * application origin must only be reachable through Cloudflare for this
     * header to be trusted.
     */
    private static function clientIp(): ?string
    {
        $cloudflareIp = trim($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
        if ($cloudflareIp !== '' && filter_var($cloudflareIp, FILTER_VALIDATE_IP)) {
            return $cloudflareIp;
        }

        $remoteIp = trim($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($remoteIp, FILTER_VALIDATE_IP) ? $remoteIp : null;
    }

    public static function record(
        mysqli $db,
        string $action,
        string $status,
        array $details = [],
        ?int $adminId = null,
        ?int $attendeeId = null
    ): void {
        try {
            $actorName = $_SESSION['admin_user']['username'] ?? null;
            $ipAddress = self::clientIp();
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
            $encodedDetails = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $stmt = $db->prepare(
                'INSERT INTO audit_logs
                 (admin_id, actor_name, action, status, attendee_id, details, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param(
                'isssisss',
                $adminId,
                $actorName,
                $action,
                $status,
                $attendeeId,
                $encodedDetails,
                $ipAddress,
                $userAgent
            );
            $stmt->execute();
            $stmt->close();
        } catch (Throwable $e) {
            error_log('Audit log write failed: ' . $e->getMessage());
        }
    }
}
