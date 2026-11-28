<p>Hello {{ $name }},</p>
<p>Please confirm that this is your email address for {{ $brandName }}.</p>
@include('shared::mail.button', ['url' => $url, 'label' => 'Confirm email address'])
