<ul class="text-sm" style="list-style: disc; padding-left: 1.25rem; line-height: 1.9; overflow-wrap: anywhere">
    @foreach ($lines as $line)
        <li>{{ $line }}</li>
    @endforeach
</ul>
