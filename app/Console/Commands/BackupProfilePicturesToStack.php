<?php

namespace App\Console\Commands;

use App\Models\User;
use Exception;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Description('Backup the profile pictures to the stack drive')]
#[Signature('proto:backup_profile_pictures_to_stack')]
class BackupProfilePicturesToStack extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $userQuery = User::query()->whereHas('media', function ($query) {
            $query->where('collection_name', 'profile_picture');
        })->select(['id']);

        $bar = $this->output->createProgressBar($userQuery->count());
        $bar->start();

        $userQuery
            ->chunkById(200, function ($users) use ($bar) {
                foreach ($users as $user) {
                    $stackPath = 'profile_pictures/'.$user->id;
                    if (Storage::disk('stack_backup')->missing($stackPath)) {
                        $media = $user->getFirstMedia('profile_picture');
                        $file = $media->getPathRelativeToRoot();
                        try {
                            $content = Storage::disk($media->disk)->get($file);
                        } catch (Exception $e) {
                            $this->error("Failed to read file for user ID {$user->id}: ".$e->getMessage());
                            $bar->advance();

                            continue;
                        }                        Storage::disk('stack_backup')->put($stackPath, $content);
                    }

                    $bar->advance();
                }
            });

        $bar->finish();
    }
}
