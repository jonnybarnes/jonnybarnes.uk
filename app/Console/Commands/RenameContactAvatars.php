<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Contact;
use App\Services\ContactAvatar;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class RenameContactAvatars extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'contacts:rename-avatars
                            {--clean : Also delete avatars for hosts without a contact, and the old default image}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Give contact avatars saved without a file extension the right one';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $avatars = Contact::all()
            ->map(fn (Contact $contact) => new ContactAvatar($contact->homepage))
            ->whereNotNull('host')
            ->unique('host');

        foreach ($avatars as $avatar) {
            if (! File::exists($avatar->legacyPath())) {
                continue;
            }

            if ($avatar->save(File::get($avatar->legacyPath()))) {
                $this->info('Renamed the avatar for '.$avatar->host);
            } else {
                $this->warn('Skipped '.$avatar->host.', the file isn’t an accepted image type');
            }
        }

        if ($this->option('clean')) {
            $this->clean($avatars->pluck('host')->all());
        }
    }

    /**
     * @param  list<string>  $hosts  The hosts that belong to a contact
     */
    private function clean(array $hosts): void
    {
        $root = public_path(ContactAvatar::DIRECTORY);

        foreach (File::directories($root) as $directory) {
            $name = basename($directory);
            // Webmention avatars have their own directory alongside the hosts
            if ($name === 'webmentions' || in_array($name, $hosts, true)) {
                continue;
            }

            File::deleteDirectory($directory);
            $this->info('Deleted '.$name);
        }

        if (File::exists($root.'/default-image')) {
            File::delete($root.'/default-image');
            $this->info('Deleted default-image');
        }
    }
}
