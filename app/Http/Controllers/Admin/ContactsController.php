<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Services\ContactAvatar;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class ContactsController extends Controller
{
    /**
     * List the currect contacts that can be edited.
     */
    public function index(): View
    {
        $contacts = Contact::all();

        return view('admin.contacts.index', compact('contacts'));
    }

    /**
     * Display the form to add a new contact.
     */
    public function create(): View
    {
        return view('admin.contacts.create');
    }

    /**
     * Process the request to add a new contact.
     */
    public function store(): RedirectResponse
    {
        $contact = new Contact;
        $contact->name = request()->input('name');
        $contact->nick = request()->input('nick');
        $contact->homepage = request()->input('homepage');
        $contact->twitter = request()->input('twitter');
        $contact->facebook = request()->input('facebook');
        $contact->save();

        return redirect('/admin/contacts');
    }

    /**
     * Show the form to edit an existing contact.
     */
    public function edit(int $contactId): View
    {
        $contact = Contact::findOrFail($contactId);

        return view('admin.contacts.edit', compact('contact'));
    }

    /**
     * Process the request to edit a contact.
     *
     * @todo   Allow saving profile pictures for people without homepages
     */
    public function update(int $contactId): RedirectResponse
    {
        $contact = Contact::findOrFail($contactId);
        $contact->name = request()->input('name');
        $contact->nick = request()->input('nick');
        $contact->homepage = request()->input('homepage');
        $contact->twitter = request()->input('twitter');
        $contact->facebook = request()->input('facebook');
        $contact->save();

        if (request()->hasFile('avatar') && (request()->input('homepage') != '')) {
            $avatar = new ContactAvatar($contact->homepage);
            if (! $avatar->save(request()->file('avatar')->getContent())) {
                return redirect('/admin/contacts/'.$contactId.'/edit')
                    ->with('error', 'The avatar isn’t an accepted image type');
            }
        }

        return redirect('/admin/contacts');
    }

    /**
     * Process the request to delete a contact.
     */
    public function destroy(int $contactId): RedirectResponse
    {
        $contact = Contact::findOrFail($contactId);
        $contact->delete();

        return redirect('/admin/contacts');
    }

    /**
     * Download the avatar for a contact.
     *
     * This method attempts to find the microformat marked-up profile image
     * from a given homepage and save it accordingly
     *
     * @return RedirectResponse|View
     */
    public function getAvatar(int $contactId)
    {
        // Initialising
        $avatarURL = null;
        $contact = Contact::findOrFail($contactId);
        if ($contact->homepage !== null && mb_strlen($contact->homepage) !== 0) {
            try {
                $response = Http::throw()->get($contact->homepage);
            } catch (RequestException $e) {
                return redirect('/admin/contacts/'.$contactId.'/edit')
                    ->with('error', 'Bad response from contact’s homepage');
            }
            $mf2 = \Mf2\parse($response->body(), $contact->homepage);
            foreach ($mf2['items'] as $microformat) {
                if (Arr::get($microformat, 'type.0') === 'h-card') {
                    // Only an image with alt text is parsed to an array
                    $photo = Arr::get($microformat, 'properties.photo.0');
                    $avatarURL = is_array($photo) ? ($photo['value'] ?? null) : $photo;
                    break;
                }
            }
            if ($avatarURL === null) {
                return redirect('/admin/contacts/'.$contactId.'/edit')
                    ->with('error', 'No photo found on the contact’s homepage');
            }

            try {
                $avatar = Http::throw()->get($avatarURL);
            } catch (RequestException $e) {
                return redirect('/admin/contacts/'.$contactId.'/edit')
                    ->with('error', 'Unable to download avatar');
            }

            if (! (new ContactAvatar($contact->homepage))->save($avatar->body())) {
                return redirect('/admin/contacts/'.$contactId.'/edit')
                    ->with('error', 'The avatar isn’t an accepted image type');
            }

            return view('admin.contacts.getavatarsuccess', ['image' => $contact->photo]);
        }

        return redirect('/admin/contacts/'.$contactId.'/edit');
    }
}
