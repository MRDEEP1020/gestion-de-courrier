<?php

namespace App\Notifications\Messages;

use Illuminate\Mail\Message;
use Illuminate\Notifications\Messages\MailMessage;
use WeakMap;

// E-mail aux couleurs de NSIA (demande du 2026-11-26 : « améliorer le message, le design et la police ») :
// en plus du message Laravel, une étiquette colorée, une phrase d'aperçu (la ligne grise sous l'objet
// dans la liste d'Outlook ou de Gmail), une fiche de détails et une note sous le bouton.
// Le gabarit est resources/views/vendor/notifications/email.blade.php, le style resources/views/vendor/mail/html/.
class MessageGec extends MailMessage
{
    // Teintes de l'étiquette : bleu marine (information), vert, orange, rouge.
    public const TONS = ['info', 'succes', 'attention', 'danger'];

    /** @var WeakMap<Message, string>|null Logo déjà joint à chaque e-mail. */
    private static ?WeakMap $logos = null;

    public function etiquette(string $texte, string $ton = 'info'): static
    {
        $this->viewData['etiquette'] = $texte;
        $this->viewData['ton'] = in_array($ton, self::TONS, true) ? $ton : 'info';

        return $this;
    }

    // Phrase d'aperçu : invisible dans l'e-mail ouvert, affichée sous l'objet dans la liste des messages.
    public function apercu(string $texte): static
    {
        $this->viewData['apercu'] = $texte;

        return $this;
    }

    /** @param array<string, string|null> $lignes Libellé => valeur ; les valeurs vides sont ignorées. */
    public function details(array $lignes): static
    {
        $this->viewData['details'] = array_filter($lignes, fn ($valeur) => filled($valeur));

        return $this;
    }

    // Petite phrase sous le bouton (ex. durée de validité du lien).
    public function note(string $texte): static
    {
        $this->viewData['note'] = $texte;

        return $this;
    }

    // Adresse du logo NSIA : image jointe à l'e-mail (s'affiche même si le serveur GEC est injoignable depuis la
    // messagerie), jointe UNE seule fois même si le gabarit est rendu deux fois (version HTML puis version texte).
    // Hors envoi réel (aperçu, tests), l'adresse publique de l'image.
    public static function logo(mixed $message): string
    {
        if (! $message instanceof Message) {
            return asset('images/nsia-logo-hd.png');
        }

        self::$logos ??= new WeakMap;

        return self::$logos[$message] ??= $message->embed(public_path('images/nsia-logo-hd.png'));
    }
}
