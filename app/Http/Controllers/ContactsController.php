<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Contact;
use Illuminate\View\View;

class ContactsController extends Controller
{
    /**
     * Show all the contacts.
     */
    public function index(): View
    {
        $contacts = Contact::all();
        foreach ($contacts as $contact) {
            $contact->homepageHost = parse_url($contact->homepage, PHP_URL_HOST);
            $contact->image = $contact->photo;
        }

        return view('contacts.index', compact('contacts'));
    }

    /**
     * Show a single contact.
     */
    public function show(Contact $contact): View
    {
        $contact->homepageHost = parse_url($contact->homepage, PHP_URL_HOST);
        $image = $contact->photo;

        return view('contacts.show', compact('contact', 'image'));
    }
}
