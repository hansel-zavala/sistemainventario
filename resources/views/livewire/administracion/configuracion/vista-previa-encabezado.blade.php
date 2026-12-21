<div class="flex items-start gap-3 rounded-lg bg-white p-3 text-[#243746]">
    <img src="{{ $imagen }}" alt="" width="54" height="54" class="size-[54px] shrink-0 object-contain">
    <div class="min-w-0 text-sm wrap-anywhere">
        @foreach ($lineas as $linea)
            <p @if ($loop->first) class="font-bold" @endif>{{ $linea }}</p>
        @endforeach
    </div>
</div>
