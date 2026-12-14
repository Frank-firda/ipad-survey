<form method="POST" action="{{ route('ipad-instances.toggle', $instance) }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="is_active" value="{{ $instance->is_active ? '0' : '1' }}">
    <button type="submit" class="btn-secondary min-w-[7rem]">
        {{ $instance->is_active ? 'Deactiveren' : 'Activeren' }}
    </button>
</form>
