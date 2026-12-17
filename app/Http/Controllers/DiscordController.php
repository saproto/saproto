<?php

namespace App\Http\Controllers;

use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Session;

class DiscordController extends Controller
{
    public function discordLinkRedirect(): RedirectResponse
    {
        $authoriseURL = 'https://discord.com/api/oauth2/authorize?';
        $params = [
            'client_id' => Config::string('proto.discord_client_id'),
            'redirect_uri' => route('api::discord::linked'),
            'response_type' => 'code',
            'scope' => 'identify',
        ];

        return Redirect::away($authoriseURL.http_build_query($params));
    }

    public function discordLinkCallback(Request $request): RedirectResponse
    {
        $tokenURL = 'https://discord.com/api/oauth2/token';
        $apiURLBase = 'https://discord.com/api/users/@me';
        $tokenData = [
            'client_id' => Config::string('proto.discord_client_id'),
            'client_secret' => Config::string('proto.discord_secret'),
            'grant_type' => 'authorization_code',
            'code' => $request->input('code'),
            'redirect_uri' => route('api::discord::linked'),
            'scope' => 'identify',
        ];

        $client = new Client;
        try {
            $accessTokenData = $client->post($tokenURL, ['form_params' => $tokenData]);
            $accessTokenData = json_decode($accessTokenData->getBody());
        } catch (ClientException|GuzzleException) {
            Session::flash('flash_message', 'Something went wrong when trying to link this Discord account. Try again later.');

            return to_route('user::dashboard::show');
        }

        $userData = Http::withToken($accessTokenData->access_token)->get($apiURLBase);
        $userData = json_decode($userData);

        if (User::query()->whereHas('discordAccount', function ($q) use ($userData) {
            $q->where('discord_id', $userData->id);
        })->exists()) {
            session()->flash('flash_message', 'This Discord account is already linked to a user!');

            return to_route('user::dashboard::show');
        }

        $user = Auth::user();
        $user->discordAccount()->updateOrCreate(['user_id' => $user->id], ['discord_id' => $userData->id]);
        $user->save();

        session()->flash('flash_message', 'Successfully linked Discord!');

        return to_route('user::dashboard::show');
    }

    public function discordUnlink(): RedirectResponse
    {
        $user = Auth::user();
        $user->discordAccount?->delete();

        session()->flash('flash_message', 'Discord account has been unlinked.');

        return to_route('user::dashboard::show');
    }
}
