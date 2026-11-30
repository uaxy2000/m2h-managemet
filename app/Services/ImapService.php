<?php

namespace App\Services;

use Carbon\Carbon;

class ImapService
{
    // Without this c-client waits for the OS defaults (minutes on an unresponsive host), longer than a web request may run
    private const NETWORK_TIMEOUT_SECONDS = 8;

    private mixed $connection = null;
    private string $mailbox;

    public function connect(string $host, int $port, string $encryption, string $username, string $password): bool
    {
        if (!extension_loaded('imap')) {
            throw new \RuntimeException('PHP IMAP extension is not loaded.');
        }

        imap_timeout(IMAP_OPENTIMEOUT, self::NETWORK_TIMEOUT_SECONDS);
        imap_timeout(IMAP_READTIMEOUT, self::NETWORK_TIMEOUT_SECONDS);
        imap_timeout(IMAP_WRITETIMEOUT, self::NETWORK_TIMEOUT_SECONDS);
        imap_errors(); // drop errors left by a previous account, so lastError() describes this one

        $flags = match ($encryption) {
            'ssl'  => '/imap/ssl/novalidate-cert',
            'tls'  => '/imap/tls/novalidate-cert',
            default => '/imap/notls',
        };

        $this->mailbox  = '{' . $host . ':' . $port . $flags . '}';
        // Read-only: syncing must never change flags (e.g. mark messages as read) in the user's mailbox
        $this->connection = @imap_open($this->mailbox . 'INBOX', $username, $password, OP_READONLY, 1);

        return $this->connection !== false;
    }

    public function lastError(): string
    {
        // Servers may answer in a local charset; invalid UTF-8 would break the JSON response of the sync endpoint
        return mb_scrub(imap_last_error() ?: 'Unknown IMAP error', 'UTF-8');
    }

    /** Returns raw folder names as returned by the server */
    public function listFolders(): array
    {
        $list = imap_list($this->connection, $this->mailbox, '*');
        if (!$list) return [];
        return array_map(fn ($f) => str_replace($this->mailbox, '', $f), $list);
    }

    /**
     * Detect the Sent folder by name. PHP's imap extension does not expose the \Sent
     * special-use flag, and Gmail localises folder names to the mailbox language
     * (e.g. "[Gmail]/Gönderilmiş Postalar").
     */
    public function detectSentFolder(): ?string
    {
        $folders = [];
        foreach ($this->listFolders() as $raw) {
            // Folder names are modified UTF-7; imap_utf7_decode() yields ISO-8859-1 and loses characters like "ş".
            $folders[$raw] = trim(mb_convert_encoding($raw, 'UTF-8', 'UTF7-IMAP'), '/');
        }

        $exact = [
            'Sent', 'Sent Items', 'Sent Messages', 'INBOX.Sent',
            '[Gmail]/Sent Mail', '[Gmail]/Gönderilmiş Postalar', 'Gönderilen',
        ];
        foreach ($folders as $raw => $name) {
            foreach ($exact as $candidate) {
                if (mb_strtolower($name) === mb_strtolower($candidate)) return $raw;
            }
        }

        foreach ($folders as $raw => $name) {
            if (stripos($name, 'sent') !== false || stripos($name, 'nderilen') !== false || stripos($name, 'nderilmi') !== false) {
                return $raw;
            }
        }

        return null;
    }

    /**
     * Fetch plain-text body of a single message by UID, max $limit chars.
     * Returns empty string if not found or binary-only.
     */
    public function fetchBody(int $uid, int $limit = 3000): string
    {
        $structure = @imap_fetchstructure($this->connection, $uid, FT_UID);
        if (!$structure) return '';

        $body = $this->extractPlainText($uid, $structure, '');
        $body = strip_tags($body);
        $body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $body = preg_replace('/\r\n|\r/', "\n", $body);
        $body = preg_replace('/\n{3,}/', "\n\n", trim($body));

        // Ensure valid UTF-8 — strip invalid bytes silently
        $body = @iconv('UTF-8', 'UTF-8//IGNORE', $body) ?: '';

        return mb_substr($body, 0, $limit);
    }

    /**
     * Return list of attachments [{name, size, mime}] for a message.
     */
    public function fetchAttachments(int $uid): array
    {
        $structure = @imap_fetchstructure($this->connection, $uid, FT_UID);
        if (!$structure || empty($structure->parts)) return [];

        $result = [];
        foreach ($structure->parts as $part) {
            $disposition = strtolower($part->ifdisposition ? $part->disposition : '');
            $name = null;

            // Check dparameters (Content-Disposition params)
            if (!empty($part->dparameters)) {
                foreach ($part->dparameters as $p) {
                    if (strtolower($p->attribute) === 'filename') { $name = $p->value; break; }
                }
            }
            // Fallback: parameters (Content-Type params)
            if (!$name && !empty($part->parameters)) {
                foreach ($part->parameters as $p) {
                    if (strtolower($p->attribute) === 'name') { $name = $p->value; break; }
                }
            }

            if (!$name) continue;
            if ($disposition === 'inline' && $part->type === TYPETEXT) continue; // skip inline text

            $name = $this->decodeHeader($name);
            $name = @iconv('UTF-8', 'UTF-8//IGNORE', $name) ?: $name;

            $result[] = [
                'name' => $name,
                'size' => $part->bytes ?? 0,
                'mime' => ($part->type === TYPEAPPLICATION ? 'application' : imap_mime_header_decode($part->subtype ?? '')[0]->text ?? '') . '/' . strtolower($part->subtype ?? 'octet-stream'),
            ];
        }

        return $result;
    }

    /** Recursively collect all text parts as [{num, encoding, subtype, charset}] */
    private function collectTextParts(object $structure, string $prefix = ''): array
    {
        $parts = [];
        if ($structure->type === TYPEMULTIPART && !empty($structure->parts)) {
            foreach ($structure->parts as $i => $part) {
                $num   = $prefix === '' ? (string)($i + 1) : $prefix . '.' . ($i + 1);
                $parts = array_merge($parts, $this->collectTextParts($part, $num));
            }
        } elseif ($structure->type === TYPETEXT) {
            $charset = 'UTF-8';
            if (!empty($structure->parameters)) {
                foreach ($structure->parameters as $p) {
                    if (strtolower($p->attribute) === 'charset') { $charset = strtoupper($p->value); break; }
                }
            }
            $parts[] = [
                'num'      => $prefix === '' ? '1' : $prefix,
                'encoding' => $structure->encoding ?? ENC7BIT,
                'subtype'  => strtolower($structure->subtype ?? 'plain'),
                'charset'  => $charset,
            ];
        }
        return $parts;
    }

    private function extractPlainText(int $uid, object $structure, string $partNum): string
    {
        $all   = $this->collectTextParts($structure);
        $plain = array_values(array_filter($all, fn ($p) => $p['subtype'] === 'plain'));
        $html  = array_values(array_filter($all, fn ($p) => $p['subtype'] === 'html'));
        $pick  = $plain[0] ?? $html[0] ?? null;
        if (!$pick) return '';

        $raw  = @imap_fetchbody($this->connection, $uid, $pick['num'], FT_UID | FT_PEEK);
        $text = $this->decodePart($raw ?: '', $pick['encoding']);

        // Convert to UTF-8 if needed
        if ($pick['charset'] !== 'UTF-8' && $pick['charset'] !== 'US-ASCII') {
            $converted = @iconv($pick['charset'], 'UTF-8//IGNORE', $text);
            if ($converted !== false) $text = $converted;
        }

        return $text;
    }

    private function decodePart(string $raw, int $encoding): string
    {
        return match ($encoding) {
            ENCBASE64          => base64_decode($raw),
            ENCQUOTEDPRINTABLE => quoted_printable_decode($raw),
            default            => $raw,
        };
    }

    /**
     * Return the decoded content of the first text/calendar or .ics part in a message.
     */
    public function fetchIcsContent(int $uid): ?string
    {
        $structure = @imap_fetchstructure($this->connection, $uid, FT_UID);
        if (!$structure) return null;

        return $this->findIcsPart($uid, $structure, '');
    }

    private function findIcsPart(int $uid, object $part, string $prefix): ?string
    {
        if ($this->isIcsPart($part)) {
            $num = $prefix ?: '1';
            $raw = @imap_fetchbody($this->connection, $uid, $num, FT_UID | FT_PEEK);
            if (!$raw) return null;
            $decoded = $this->decodePart($raw, $part->encoding ?? ENC7BIT);
            // Ensure valid UTF-8
            return @iconv('UTF-8', 'UTF-8//IGNORE', $decoded) ?: $decoded;
        }

        if (($part->type ?? 0) === TYPEMULTIPART && !empty($part->parts)) {
            foreach ($part->parts as $i => $sub) {
                $num    = $prefix === '' ? (string)($i + 1) : $prefix . '.' . ($i + 1);
                $result = $this->findIcsPart($uid, $sub, $num);
                if ($result !== null) return $result;
            }
        }

        return null;
    }

    private function isIcsPart(object $part): bool
    {
        $type    = $part->type ?? 0;
        $subtype = strtolower($part->subtype ?? '');

        if ($type === TYPETEXT && $subtype === 'calendar') return true;
        if ($type === TYPEAPPLICATION && in_array($subtype, ['ics', 'calendar'])) return true;

        foreach (array_merge($part->parameters ?? [], $part->dparameters ?? []) as $p) {
            if (in_array(strtolower($p->attribute), ['name', 'filename'])) {
                if (str_ends_with(strtolower($p->value), '.ics')) return true;
            }
        }

        return false;
    }

    /** Open a folder read-only. Returns its UIDVALIDITY, or null if the folder cannot be opened. */
    public function openFolder(string $folderRaw): ?int
    {
        $fullFolder = $this->mailbox . $folderRaw;
        if (!@imap_reopen($this->connection, $fullFolder, OP_READONLY)) {
            return null;
        }

        $status = @imap_status($this->connection, $fullFolder, SA_UIDVALIDITY);
        return $status ? (int) $status->uidvalidity : 0;
    }

    /** UIDs (ascending) in the open folder since a date, one day earlier to avoid timezone boundary issues. */
    public function searchSince(Carbon $since): array
    {
        $criteria = 'SINCE "' . $since->copy()->subDay()->format('d-M-Y') . '"';

        $uids = @imap_search($this->connection, $criteria, SE_UID) ?: [];
        sort($uids, SORT_NUMERIC);
        return $uids;
    }

    /** Parsed headers only (one round trip) — enough to decide whether the message concerns a lead. */
    public function fetchHeader(int $uid): ?array
    {
        $header = @imap_fetchheader($this->connection, $uid, FT_UID);
        return $header ? $this->parseHeader($header, $uid) : null;
    }

    /** Body, attachment list and calendar invite — fetched only for messages that match a lead. */
    public function fetchContent(int $uid): array
    {
        try { $body = $this->fetchBody($uid); }               catch (\Throwable) { $body = ''; }
        try { $attachments = $this->fetchAttachments($uid); } catch (\Throwable) { $attachments = []; }
        try { $ics = $this->fetchIcsContent($uid); }          catch (\Throwable) { $ics = null; }

        return ['body' => $body, 'attachments' => $attachments, 'ics_content' => $ics];
    }

    private function parseHeader(string $raw, int $uid): ?array
    {
        $headers = @imap_rfc822_parse_headers($raw);
        if (!$headers) return null;

        $messageId = trim($headers->message_id ?? '');
        if (empty($messageId)) {
            $messageId = 'uid-' . $uid . '-' . ($headers->date ?? uniqid());
        }

        return [
            'message_id' => $messageId,
            'subject'    => $this->decodeHeader($headers->subject ?? '(no subject)'),
            'date'       => isset($headers->date) ? $this->parseEmailDate($headers->date) : now(),
            'from'       => $this->extractAddresses($headers->from ?? []),
            'to'         => $this->extractAddresses($headers->to ?? []),
            'cc'         => $this->extractAddresses($headers->cc ?? []),
            'bcc'        => $this->extractAddresses($headers->bcc ?? []),
        ];
    }

    private function parseEmailDate(string $raw): \Carbon\Carbon
    {
        // RFC 2822 allows comments in parentheses, e.g. "+0300 (+03)" — strip them
        $clean = preg_replace('/\s*\([^)]*\)/', '', $raw);
        $clean = trim($clean);
        try {
            // Convert to app timezone so MySQL stores local time consistently
            return Carbon::parse($clean)->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return now();
        }
    }

    private function extractAddresses(array $list): array
    {
        return array_values(array_filter(array_map(function ($addr) {
            $email = trim(($addr->mailbox ?? '') . '@' . ($addr->host ?? ''));
            return filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : null;
        }, $list)));
    }

    private function decodeHeader(string $value): string
    {
        $parts = @imap_mime_header_decode($value);
        if (!$parts) return $value;
        return implode('', array_map(fn ($p) => $p->text, $parts));
    }

    public function close(): void
    {
        if ($this->connection) {
            @imap_close($this->connection);
            $this->connection = null;
        }
        // c-client queues errors and dumps them as notices at shutdown otherwise
        imap_errors();
        imap_alerts();
    }
}
