<template id="record-action-icons">
    @foreach(['eye','edit','trash','printer','download','file-plus','file','payment','history','pin','check','ban','restore','more','link','receipt','settings'] as $name)
        <span data-icon="{{ $name }}">@include('components.nav-icon', ['name' => $name])</span>
    @endforeach
</template>
