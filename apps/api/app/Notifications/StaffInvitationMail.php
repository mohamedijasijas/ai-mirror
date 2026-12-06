<?php
namespace App\Notifications;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;
class StaffInvitationMail extends Notification
{
    public function __construct(public string $businessName, public string $roleLabel, public string $url) {}
    public function via(object $notifiable): array { return ['mail']; }
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Join '.$this->businessName.' on AI Mirror')->greeting('You are invited')->line($this->businessName.' invited you to join as '.$this->roleLabel.'.')->action('Review invitation', $this->url)->line('This invitation expires in 7 days. A new account does not need to create a business.')->line('Accept only if you expected this invitation. Keep this private link to yourself.');
    }
}
