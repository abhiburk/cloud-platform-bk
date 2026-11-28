<p>Hello {{ $name }},</p>
<p>We received a request to reset the password of your {{ $brandName }} account. The link works once and expires in {{ $minutes }} minutes.</p>
@include('shared::mail.button', ['url' => $url, 'label' => 'Choose a new password'])
<p>If you did not ask for this, you can ignore this email; your password stays the same.</p>
