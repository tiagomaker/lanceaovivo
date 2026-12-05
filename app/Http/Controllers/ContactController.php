<?php

namespace App\Http\Controllers;

use App\Notifications\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

/** The contact form at the bottom of the home page: a message mailed to the site's owner. */
class ContactController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:120'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
            // Hidden from people; bots fill every field.
            'website' => ['nullable', 'max:0'],
        ], [
            'website.max' => 'Não foi possível enviar a mensagem.',
        ], [
            'name' => 'nome',
            'email' => 'e-mail',
            'message' => 'mensagem',
        ]);

        Notification::route('mail', config('lanceaovivo.contact_email'))
            ->notify(new ContactMessage($data['name'], $data['email'], $data['message']));

        return back();
    }
}
