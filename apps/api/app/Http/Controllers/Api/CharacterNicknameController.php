<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\CharacterNickname;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Apelidos editados pela equipe (`character.nicknames.manage`). Tirar um da importação só o
 * esconde, para a próxima importação não trazê-lo de volta; um da equipe sai de vez.
 */
class CharacterNicknameController extends Controller
{
    public function index(Request $request, Character $character): JsonResponse
    {
        $this->authorizeStaff($request, $character);

        return response()->json(['data' => $character->characterNicknames()->orderBy('id')->get()->map($this->item(...))->values()]);
    }

    public function store(Request $request, Character $character): JsonResponse
    {
        $this->authorizeStaff($request, $character);
        $nickname = trim((string) $request->validate(['nickname' => ['required', 'string', 'max:100']])['nickname']);
        abort_if($nickname === '', 422, 'The nickname field is required.');

        $existing = $character->characterNicknames()->whereRaw('LOWER(nickname) = ?', [mb_strtolower($nickname)])->first();
        if ($existing && ! $existing->hidden_at) {
            return response()->json(['message' => 'This character already has this nickname.', 'errors' => ['nickname' => ['Esse apelido já existe.']]], 422);
        }
        // A mesma grafia escondida volta a aparecer, em vez de virar um segundo apelido.
        $existing?->update(['hidden_at' => null]);
        $saved = $existing ?? CharacterNickname::create(['character_id' => $character->id, 'nickname' => $nickname, 'origin' => CharacterNickname::STAFF]);

        return response()->json(['data' => $this->item($saved->refresh())], $existing ? 200 : 201);
    }

    public function destroy(Request $request, CharacterNickname $nickname): JsonResponse
    {
        $this->authorizeStaff($request, $nickname->character);
        if ($nickname->origin === CharacterNickname::STAFF) {
            $nickname->delete();

            return response()->json(['data' => null]);
        }
        $nickname->update(['hidden_at' => $nickname->hidden_at ?? now()]);

        return response()->json(['data' => $this->item($nickname)]);
    }

    public function restore(Request $request, CharacterNickname $nickname): JsonResponse
    {
        $this->authorizeStaff($request, $nickname->character);
        $nickname->update(['hidden_at' => null]);

        return response()->json(['data' => $this->item($nickname)]);
    }

    private function authorizeStaff(Request $request, ?Character $character): void
    {
        abort_unless($request->user()->can('character.nicknames.manage'), 403);
        abort_if(! $character || $character->source !== config('services.anime.provider'), 404);
    }

    /** @return array{id: int, nickname: string, label: string, origin: string, hidden: bool} */
    private function item(CharacterNickname $nickname): array
    {
        return [
            'id' => $nickname->id,
            'nickname' => $nickname->nickname,
            'label' => CharacterNickname::display($nickname->nickname),
            'origin' => $nickname->origin,
            'hidden' => $nickname->hidden_at !== null,
        ];
    }
}
