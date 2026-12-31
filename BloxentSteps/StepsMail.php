<?php

namespace Paymenter\Extensions\Others\BloxentSteps;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\View\Compilers\BladeCompiler;

/** A mail in the frame of the shop. What people wrote is escaped and never run as a template. */
class StepsMail extends Mailable
{
    public function __construct(public string $title, public string $said, public string $link, public string $button) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        $frame = fn (string $which): string => BladeCompiler::render((string) config("settings.mail_$which"));

        return new Content(htmlString: $frame('header').'<div dir="'.(in_array(app()->getLocale(), ['ar', 'fa', 'he', 'ur'], true) ? 'rtl' : 'ltr').'"><h1>'.e($this->title).'</h1><p>'.nl2br(e($this->said)).'</p><div class="action"><a class="button button-blue" href="'.e($this->link).'">'.e($this->button).'</a></div></div>'.$frame('footer'));
    }
}
