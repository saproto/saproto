<?php

namespace App\Console\Commands;

use App\Http\Controllers\LdapController;
use App\Mail\UtwenteCleanup;
use App\Models\User;
use App\Models\UtLogin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Sentry\Severity;

use function Sentry\captureMessage;

#[Description('Verifies all currently linked UT accounts for being valid, and check studies.')]
#[Signature('proto:checkutaccounts')]
class CheckUtwenteAccounts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $utLogins = UtLogin::query()->whereNotNull('username')->get();

        $userSns = implode('', $utLogins->pluck('username')->map(fn ($username): string => '(cn='.strtolower((string) $username).')')->all());
        $this->info('Checking '.$utLogins->count().' UTwente accounts.');

        $unlinked = [];

        $remoteusers = LdapController::searchUtwente("(&(extensionattribute6=actief)(|{$userSns}))");
        if (property_exists($remoteusers, 'error')) {

            Mail::queue(new UtwenteCleanup(['Something went wrong with the LDAP Server! Contact the HYT ASAP'])->onQueue('high'));

            captureMessage('Could not access the LDAP to sync the UT accounts!', Severity::fatal());
            $this->error($remoteusers->error);

            return;
        }

        $remoteusers = collect($remoteusers->result)->pluck('cn');

        foreach ($utLogins as $login) {
            if ($remoteusers->filter(fn ($item): bool => strtolower((string) $item) === strtolower((string) $login->username))->isEmpty()) {
                $msg = "Not found: {$login->username} (".$login->user->name.')';
                $this->info($msg);
                $unlinked[] = $msg;
                $login->delete();
            }
        }

        Mail::queue(new UtwenteCleanup($unlinked)->onQueue('high'));

        $this->info('Done');
    }
}
