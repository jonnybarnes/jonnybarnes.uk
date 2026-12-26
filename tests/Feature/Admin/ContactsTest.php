<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContactsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        if (file_exists(public_path().'/assets/profile-images/tantek.com/image.png')) {
            unlink(public_path().'/assets/profile-images/tantek.com/image.png');
            rmdir(public_path().'/assets/profile-images/tantek.com');
        }
        parent::tearDown();
    }

    #[Test]
    public function contact_index_page_loads(): void
    {
        $user = User::factory()->make();

        $response = $this->actingAs($user)->get('/admin/contacts');
        $response->assertViewIs('admin.contacts.index');
    }

    #[Test]
    public function contact_create_page_loads(): void
    {
        $user = User::factory()->make();

        $response = $this->actingAs($user)->get('/admin/contacts/create');
        $response->assertViewIs('admin.contacts.create');
    }

    #[Test]
    public function admin_can_create_new_contact(): void
    {
        $user = User::factory()->make();

        $this->actingAs($user)->post('/admin/contacts', [
            'name' => 'Fred Bloggs',
            'nick' => 'fred',
            'homepage' => 'https://fred.blog/gs',
        ]);
        $this->assertDatabaseHas('contacts', [
            'name' => 'Fred Bloggs',
            'nick' => 'fred',
            'homepage' => 'https://fred.blog/gs',
        ]);
    }

    #[Test]
    public function admin_can_see_form_to_edit_contact(): void
    {
        $user = User::factory()->make();
        $contact = Contact::factory()->create();

        $response = $this->actingAs($user)->get('/admin/contacts/'.$contact->id.'/edit');
        $response->assertViewIs('admin.contacts.edit');
    }

    #[Test]
    public function admin_can_update_contact(): void
    {
        $user = User::factory()->make();
        $contact = Contact::factory()->create();

        $this->actingAs($user)->post('/admin/contacts/'.$contact->id, [
            '_method' => 'PUT',
            'name' => 'Tantek Celik',
            'nick' => 'tantek',
            'homepage' => 'https://tantek.com',
            'twitter' => 't',
        ]);
        $this->assertDatabaseHas('contacts', [
            'name' => 'Tantek Celik',
            'homepage' => 'https://tantek.com',
        ]);
    }

    #[Test]
    public function admin_can_edit_contact_and_upload_avatar(): void
    {
        copy(__DIR__.'/../../aaron.png', sys_get_temp_dir().'/tantek.png');
        $path = sys_get_temp_dir().'/tantek.png';
        $file = new UploadedFile($path, 'tantek.png', 'image/png', null, true);
        $user = User::factory()->make();
        $contact = Contact::factory()->create();

        $this->actingAs($user)->post('/admin/contacts/'.$contact->id, [
            '_method' => 'PUT',
            'name' => 'Tantek Celik',
            'nick' => 'tantek',
            'homepage' => 'https://tantek.com',
            'twitter' => 't',
            'avatar' => $file,
        ]);
        $this->assertFileEquals(
            __DIR__.'/../../aaron.png',
            public_path().'/assets/profile-images/tantek.com/image.png'
        );
    }

    #[Test]
    public function admin_can_delete_contact(): void
    {
        $user = User::factory()->make();
        $contact = Contact::factory()->create(['nick' => 'tantek']);

        $this->assertDatabaseHas('contacts', [
            'nick' => 'tantek',
        ]);

        $this->actingAs($user)->post('/admin/contacts/'.$contact->id, [
            '_method' => 'DELETE',
        ]);
        $this->assertDatabaseMissing('contacts', [
            'nick' => 'tantek',
        ]);
    }

    #[Test]
    public function admin_can_trigger_retrieval_of_remote_avatar(): void
    {
        $html = <<<'HTML'
        <div class="h-card">
            <img class="u-photo" alt="" src="http://tantek.com/tantek.png">
        </div>
        HTML;
        $file = file_get_contents(__DIR__.'/../../aaron.png');
        Http::fake([
            '*' => Http::sequence()
                ->push($html, 200, ['Content-Type' => 'text/html'])
                ->push($file, 200, ['Content-Type' => 'image/png']),
        ]);
        $user = User::factory()->make();
        $contact = Contact::factory()->create([
            'homepage' => 'https://tantek.com',
        ]);

        $this->actingAs($user)->get('/admin/contacts/'.$contact->id.'/getavatar');

        $this->assertFileEquals(
            __DIR__.'/../../aaron.png',
            public_path().'/assets/profile-images/tantek.com/image.png'
        );
    }

    #[Test]
    public function getting_remote_avatar_fails_gracefully_with_remote_not_found(): void
    {
        Http::fake([
            '*' => Http::response('', 404),
        ]);
        $user = User::factory()->make();
        $contact = Contact::factory()->create();

        $response = $this->actingAs($user)->get('/admin/contacts/'.$contact->id.'/getavatar');

        $response->assertRedirect('/admin/contacts/'.$contact->id.'/edit');
    }

    #[Test]
    public function getting_remote_avatar_fails_gracefully_with_remote_error(): void
    {
        $html = <<<'HTML'
        <div class="h-card">
            <img class="u-photo" src="http://tantek.com/tantek.png">
        </div>
        HTML;
        Http::fake([
            '*' => Http::sequence()
                ->push($html, 200, ['Content-Type' => 'text/html'])
                ->push('', 404),
        ]);
        $user = User::factory()->make();
        $contact = Contact::factory()->create();

        $response = $this->actingAs($user)->get('/admin/contacts/'.$contact->id.'/getavatar');

        $response->assertRedirect('/admin/contacts/'.$contact->id.'/edit');
        $response->assertSessionHas('error', 'Unable to download avatar');
    }

    #[Test]
    public function getting_remote_avatar_fails_gracefully_for_contact_with_no_hompage(): void
    {
        $contact = Contact::create([
            'nick' => 'fred',
            'name' => 'Fred Bloggs',
        ]);
        $user = User::factory()->make();

        $response = $this->actingAs($user)->get('/admin/contacts/'.$contact->id.'/getavatar');

        $response->assertRedirect('/admin/contacts/'.$contact->id.'/edit');
    }

    #[Test]
    public function uploaded_avatar_must_be_an_image(): void
    {
        $user = User::factory()->make();
        $contact = Contact::factory()->create();

        $response = $this->actingAs($user)->post('/admin/contacts/'.$contact->id, [
            '_method' => 'PUT',
            'name' => 'Tantek Celik',
            'nick' => 'tantek',
            'homepage' => 'https://tantek.com',
            'avatar' => UploadedFile::fake()->createWithContent('tantek.png', '<html>Not an image</html>'),
        ]);

        $response->assertRedirect('/admin/contacts/'.$contact->id.'/edit');
        $response->assertSessionHas('error');
        $this->assertDirectoryDoesNotExist(public_path('/assets/profile-images/tantek.com'));
    }

    #[Test]
    public function remote_avatar_must_be_an_image(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push('<div class="h-card"><img class="u-photo" alt="" src="https://tantek.com/tantek.png"></div>')
                ->push('<html>Not an image</html>'),
        ]);
        $user = User::factory()->make();
        $contact = Contact::factory()->create(['homepage' => 'https://tantek.com']);

        $response = $this->actingAs($user)->get('/admin/contacts/'.$contact->id.'/getavatar');

        $response->assertRedirect('/admin/contacts/'.$contact->id.'/edit');
        $response->assertSessionHas('error');
        $this->assertDirectoryDoesNotExist(public_path('/assets/profile-images/tantek.com'));
    }

    #[Test]
    public function remote_avatar_is_found_when_the_photo_has_no_alt(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push('<div class="h-card"><img class="u-photo" src="/tantek.png"></div>')
                ->push(file_get_contents(__DIR__.'/../../aaron.png')),
        ]);
        $user = User::factory()->make();
        $contact = Contact::factory()->create(['homepage' => 'https://tantek.com']);

        $this->actingAs($user)->get('/admin/contacts/'.$contact->id.'/getavatar')->assertOk();

        $this->assertFileEquals(
            __DIR__.'/../../aaron.png',
            public_path().'/assets/profile-images/tantek.com/image.png'
        );
    }

    #[Test]
    public function getting_remote_avatar_says_when_there_is_no_photo(): void
    {
        Http::fake(['*' => Http::response('<div class="h-card">Tantek</div>')]);
        $user = User::factory()->make();
        $contact = Contact::factory()->create(['homepage' => 'https://tantek.com']);

        $response = $this->actingAs($user)->get('/admin/contacts/'.$contact->id.'/getavatar');

        $response->assertRedirect('/admin/contacts/'.$contact->id.'/edit');
        $response->assertSessionHas('error', 'No photo found on the contact’s homepage');
    }
}
