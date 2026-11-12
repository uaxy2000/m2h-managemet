<?php

namespace App\Http\Controllers;

use App\Models\Board;
use App\Models\BoardCard;
use App\Models\CardLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CardLinkController extends Controller
{
    /**
     * Add a link to a card — from the Links tab, or "Pin to card" on a link inside a note.
     * recording: "1"/"0" from the form, "auto" when pinned (video providers become the recording).
     */
    public function store(Request $request, Board $board, BoardCard $card): RedirectResponse
    {
        $this->authorizeCard($board, $card);

        $data = $request->validate([
            'url'       => ['required', 'string', 'max:1000', 'url:http,https'],
            'label'     => ['nullable', 'string', 'max:191'],
            'recording' => ['nullable', 'in:0,1,auto'],
            'tab'       => ['nullable', 'in:notes,links'],
        ]);

        $url       = trim($data['url']);
        $provider  = CardLink::detect($url);
        $recording = ($data['recording'] ?? 'auto') === 'auto' ? $provider['video'] : $data['recording'] === '1';
        $label     = trim((string) ($data['label'] ?? '')) ?: null;
        $tab       = $data['tab'] ?? 'links';

        if ($card->links()->where('url', $url)->exists()) {
            return back()->with('link_success', 'This link is already on the card.')
                ->with('opened_card', $card->id)->with('opened_tab', $tab);
        }

        $card->links()->create([
            'url'          => $url,
            'label'        => $label,
            'is_recording' => $recording,
            'created_by'   => auth()->id(),
        ]);

        return back()
            ->with('link_success', $recording ? 'Recording link added to the card.' : 'Link added to the card.')
            ->with('opened_card', $card->id)
            ->with('opened_tab', $tab);
    }

    public function toggleRecording(Board $board, BoardCard $card, CardLink $link): RedirectResponse
    {
        $this->authorizeCard($board, $card);
        abort_unless($link->card_id === $card->id, 404);

        $link->update(['is_recording' => !$link->is_recording]);

        return back()
            ->with('link_success', $link->is_recording ? 'Marked as recording.' : 'No longer marked as recording.')
            ->with('opened_card', $card->id)
            ->with('opened_tab', 'links');
    }

    public function destroy(Board $board, BoardCard $card, CardLink $link): RedirectResponse
    {
        $this->authorizeCard($board, $card);
        abort_unless($link->card_id === $card->id, 404);

        $link->delete();

        return back()->with('link_success', 'Link removed.')
            ->with('opened_card', $card->id)
            ->with('opened_tab', 'links');
    }

    private function authorizeCard(Board $board, BoardCard $card): void
    {
        abort_unless($card->board_id === $board->id, 404);
        abort_unless($card->canWrite(auth()->user()), 403);
    }
}
