<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmailSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ImapSettingController extends Controller
{
    public function index()
    {
        $settings = Setting::whereIn('key', [
            'imap_host', 'imap_port', 'imap_encryption',
            'imap_username', 'imap_enabled', 'imap_last_sync_at', 'imap_sync_token',
        ])->pluck('value', 'key');

        $users = User::whereNotNull('imap_host')
            ->orWhere('imap_enabled', true)
            ->orderBy('name')
            ->get();

        $allUsers = User::whereHas('company', fn ($q) => $q->where('type', 'internal'))
            ->orderBy('name')->get();

        $imapStatus = EmailSyncService::statuses();

        return view('settings.email-imap.index', compact('settings', 'users', 'allUsers', 'imapStatus'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'imap_host'       => 'required|string|max:255',
            'imap_port'       => 'required|integer|min:1|max:65535',
            'imap_encryption' => 'required|in:ssl,tls,none',
            'imap_username'   => 'required|string|max:255',
            'imap_password'   => 'nullable|string|max:255',
            'imap_enabled'    => 'boolean',
        ]);

        Setting::set('imap_host',       $data['imap_host']);
        Setting::set('imap_port',       $data['imap_port']);
        Setting::set('imap_encryption', $data['imap_encryption']);
        Setting::set('imap_username',   $data['imap_username']);
        Setting::set('imap_enabled',    $data['imap_enabled'] ?? '0');

        if (!empty($data['imap_password'])) {
            Setting::set('imap_password', encrypt($data['imap_password']));
        }

        // Generate sync token if not exists
        if (!Setting::get('imap_sync_token')) {
            Setting::set('imap_sync_token', Str::random(48));
        }

        return back()->with('success', 'Shared IMAP settings saved.');
    }

    public function regenerateToken()
    {
        Setting::set('imap_sync_token', Str::random(48));
        return back()->with('success', 'Sync token regenerated.');
    }

    public function updateUser(Request $request, User $user, EmailSyncService $sync)
    {
        $data = $request->validate([
            'imap_host'       => 'nullable|string|max:255',
            'imap_port'       => 'nullable|integer|min:1|max:65535',
            'imap_encryption' => 'nullable|in:ssl,tls,none',
            'imap_user'       => 'nullable|string|max:255',
            'imap_password'   => 'nullable|string|max:255',
            'imap_enabled'    => 'boolean',
        ]);

        $update = [
            'imap_host'       => $data['imap_host'] ?? null,
            'imap_port'       => $data['imap_port'] ?? 993,
            'imap_encryption' => $data['imap_encryption'] ?? 'ssl',
            'imap_user'       => $data['imap_user'] ?? null,
            'imap_enabled'    => $data['imap_enabled'] ?? false,
        ];

        if (!empty($data['imap_password'])) {
            $update['imap_pass_enc'] = encrypt($data['imap_password']);
        }

        $user->update($update);

        if (!$user->imap_enabled) {
            return back()->with('success', $user->name . ' IMAP settings saved.');
        }

        // Log in right away, so a wrong host or app password shows up now instead of after the next scheduled sync
        $error = $sync->testUser($user);

        return $error === null
            ? back()->with('success', $user->name . ' IMAP settings saved — login OK.')
            : back()->with('error', $user->name . ' IMAP settings saved, but login failed: ' . $error);
    }

    public function syncNow(EmailSyncService $sync)
    {
        $results = collect($sync->syncAll());
        $total   = $results->sum('synced');
        $pending = $results->whereIn('status', ['partial', 'deferred'])->pluck('mailbox');
        $failed  = $results->where('status', 'error');

        return back()->with('success', "Sync complete — {$total} new email(s) added to timelines."
            . ($pending->isNotEmpty() ? ' Not finished yet: ' . $pending->implode(', ')
                . '. The scheduled sync (every 15 min) continues where this one stopped, or press Sync Now again.' : '')
            . ($failed->isNotEmpty() ? ' Could not connect: ' . $failed->map(fn ($r) => $r['mailbox'] . ' (' . $r['error'] . ')')->implode(', ')
                . ' — check the IMAP settings.' : ''));
    }

    public function resetSyncDate()
    {
        Setting::set('imap_last_sync_at', null);
        // Forget processed message positions too, otherwise the re-scan would skip them
        Setting::where('key', 'like', 'imap_uid:%')->delete();
        return back()->with('success', 'Sync date reset — next sync will scan the last 7 days.');
    }
}
