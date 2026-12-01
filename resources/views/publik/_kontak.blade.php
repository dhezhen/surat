<address style="font-style: normal">
    <strong>{{ $pengelola }}</strong>
    @foreach ($identitas['alamat'] as $baris)
        <br>{{ $baris }}
    @endforeach
    @if ($identitas['kontak_email'])
        <br>Email: <a href="mailto:{{ $identitas['kontak_email'] }}" class="text-indigo-800 underline">{{ $identitas['kontak_email'] }}</a>
    @endif
</address>
