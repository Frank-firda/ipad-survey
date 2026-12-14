<x-app-layout>
    @php
        $isEditing = (bool) $ipadInstance;
        $formAction = $isEditing ? route('ipad-instances.update', $ipadInstance) : route('ipad-instances.store');
        $previewCode = 'FIR-82K9-PQ4M';
        $defaultQuestion = \App\Models\IpadInstance::DEFAULT_PROMPT;
        // Keep in sync with IpadInstanceController::WORKSHOPS and resources/js/instance-form.js.
        $presetWorkshops = [
            'Workshop Software Development',
            'Workshop Media & Design',
            'Workshop Techniek',
            'Workshop Zorg & Welzijn',
            'Workshop Ondernemen',
        ];
        $questionText = old('question_text', $ipadInstance?->question_text ?? $defaultQuestion);
        $headerText = old('header_text', $ipadInstance?->header_text);
        $collectErrors = function (string ...$keys) use ($errors): array {
            $messages = [];

            foreach ($keys as $key) {
                foreach ($errors->get($key) as $value) {
                    foreach ((array) $value as $message) {
                        if (is_string($message) && $message !== '') {
                            $messages[$message] = $message;
                        }
                    }
                }
            }

            return array_values($messages);
        };
        $workshopMessages = $collectErrors('workshops', 'workshops.*');
        $answerMessages = $collectErrors('workshops.*.answer_options', 'workshops.*.answer_options.*');
        $formConfig = [
            'presets' => $presetWorkshops,
            'rows' => $workshopRows,
            'previewVisible' => $isEditing || filled(old('name')) || count($workshopRows) > 0,
            'fieldErrors' => $errors->getMessages(),
        ];
    @endphp
    <div x-data="instanceForm(@js($formConfig))">
        <x-admin-topbar :crumbs="[
            ['label' => 'Dashboard', 'href' => route('ipad-instances.index')],
            ['label' => $isEditing ? 'Instantie aanpassen' : 'Nieuwe instantie'],
        ]" />

        <main class="px-4 pb-8 pt-[30px] sm:px-6 lg:px-[68px]">
            <x-page-heading
                :title="$isEditing ? 'iPad-instantie aanpassen' : 'Nieuwe iPad-instantie aanmaken'"
                :description="$isEditing
                    ? 'Werk de gegevens, workshops en antwoordopties van deze iPad-kiosk bij.'
                    : 'Configureer een nieuwe iPad-kiosk en koppel deze aan één of meerdere workshops.'"
            >
                <x-slot name="actions">
                    <a href="{{ route('ipad-instances.index') }}" class="btn-secondary gap-[7px] px-3 text-[12px]">
                        <svg class="h-[15px] w-[15px]" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M10 3.5 5.5 8 10 12.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Terug naar overzicht
                    </a>
                </x-slot>
            </x-page-heading>

            @if (session('error'))
                <div role="alert" class="alert-error mb-4">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div role="alert" class="alert-error mb-4">
                    @if (session()->hasOldInput())
                        De iPad-instantie kon niet worden opgeslagen. Je invoer is bewaard. Controleer de gemarkeerde velden.
                    @else
                        Controleer de gemarkeerde velden en probeer het opnieuw.
                    @endif
                </div>
            @endif

            <form id="instance-form" method="POST" action="{{ $formAction }}" class="panel" @submit="prepareSubmit($event)">
                @csrf
                @if ($isEditing)
                    @method('PUT')
                @endif

                <section class="px-[23px] py-[17px]">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="grid h-[34px] w-[34px] shrink-0 place-items-center bg-firda-mist text-firda-primary" aria-hidden="true">
                            <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M7 3h7l5 5v13H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path stroke-linecap="round" stroke-width="1.7" d="M14 3v6h5M9 13h6m-6 4h6"/></svg>
                        </span>
                        <h2 class="text-[16px] font-semibold leading-[22px] text-firda-ink">Algemene gegevens</h2>
                        <span class="ml-auto text-[11px] font-semibold text-firda-muted">01</span>
                    </div>
                    <label for="name" class="block text-[13px] font-semibold leading-[19px] text-firda-ink">Naam van de instantie <span class="text-firda-danger">*</span></label>
                    <input id="name" name="name" type="text" maxlength="200" value="{{ old('name', $ipadInstance?->name) }}" placeholder="Bijvoorbeeld: iPad Hoofdingang" required @input="previewVisible = Boolean($event.target.value) || selected.length > 0" aria-describedby="name-help name-error" class="mt-2 h-[42px] w-full px-3 {{ $errors->has('name') ? 'border-firda-danger' : '' }}">
                    @error('name') <p id="name-error" class="mt-1 text-[13px] font-medium text-firda-danger">{{ $message }}</p> @enderror
                    <p id="name-help" class="mt-1 text-[12px] leading-[17px] text-firda-muted">Geef deze iPad-instantie een herkenbare naam.</p>

                    <label for="description" class="mt-4 block text-[13px] font-semibold leading-[19px] text-firda-ink">Beschrijving <span class="ml-1 font-normal text-firda-muted">(optioneel)</span></label>
                    <textarea id="description" name="description" rows="2" maxlength="1000" placeholder="Beschrijf eventueel de locatie of het doel van deze iPad." class="mt-2 min-h-[59px] w-full resize-y px-3 py-2 {{ $errors->has('description') ? 'border-firda-danger' : '' }}">{{ old('description', $ipadInstance?->description) }}</textarea>
                    @error('description') <p class="mt-1 text-[13px] font-medium text-firda-danger">{{ $message }}</p> @enderror

                    <label for="header_text" class="mt-4 block text-[13px] font-semibold leading-[19px] text-firda-ink">Koptekst <span class="ml-1 font-normal text-firda-muted">(optioneel)</span></label>
                    <textarea id="header_text" name="header_text" rows="2" maxlength="1000" aria-describedby="header-text-help header-text-error" placeholder="Tekst bovenaan de enquête" class="mt-2 min-h-[59px] w-full resize-y px-3 py-2 {{ $errors->has('header_text') ? 'border-firda-danger' : '' }}">{{ $headerText }}</textarea>
                    @error('header_text') <p id="header-text-error" class="mt-1 text-[13px] font-medium text-firda-danger">{{ $message }}</p> @enderror
                    <p id="header-text-help" class="mt-1 text-[12px] leading-[17px] text-firda-muted">Optioneel. Maximaal 1000 tekens.</p>

                    <label for="question_text" class="mt-4 block text-[13px] font-semibold leading-[19px] text-firda-ink">Vraagtekst @if ($isEditing)<span class="text-firda-danger">*</span>@endif</label>
                    <textarea id="question_text" name="question_text" rows="2" maxlength="1000" @if ($isEditing) required @endif aria-describedby="question-text-help question-text-error" class="mt-2 min-h-[59px] w-full resize-y px-3 py-2 {{ $errors->has('question_text') ? 'border-firda-danger' : '' }}">{{ $questionText }}</textarea>
                    @error('question_text') <p id="question-text-error" class="mt-1 text-[13px] font-medium text-firda-danger">{{ $message }}</p> @enderror
                    <p id="question-text-help" class="mt-1 text-[12px] leading-[17px] text-firda-muted">De vraag die bezoekers zien. Maximaal 1000 tekens. Standaard: {{ $defaultQuestion }}</p>
                </section>

                <section class="border-t border-firda-line px-[23px] py-[17px]">
                    <div class="mb-4 flex items-start gap-3">
                        <span class="grid h-[34px] w-[34px] shrink-0 place-items-center bg-firda-mist text-firda-primary" aria-hidden="true">
                            <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="m12 3 9 5-9 5-9-5 9-5Z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-[16px] font-semibold leading-[22px] text-firda-ink">Workshops koppelen</h2>
                            <p class="mt-0.5 text-[13px] leading-[18px] text-firda-muted">Selecteer vaste workshops of voeg een eigen workshopnaam toe.</p>
                        </div>
                        <span class="text-[11px] font-semibold text-firda-muted">02</span>
                    </div>
                    <div class="mb-3 flex flex-wrap items-center gap-3">
                        <div class="relative min-w-[220px] flex-1">
                            <label class="sr-only" for="workshop-search">Zoek een workshop</label>
                            <svg class="pointer-events-none absolute left-3 top-3 h-4 w-4 text-firda-stroke" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" stroke-width="1.7"/><path stroke-linecap="round" stroke-width="1.7" d="m16 16 4 4"/></svg>
                            <input id="workshop-search" type="search" x-model="search" placeholder="Zoek een workshop..." class="h-10 w-full pl-9 pr-3">
                        </div>
                        <span class="bg-firda-mist px-3 py-1.5 text-[13px] font-semibold text-firda-primary" aria-live="polite"><span x-text="selected.length"></span> workshops geselecteerd</span>
                    </div>
                    <div class="grid gap-[7px] sm:grid-cols-2">
                        @foreach ($presetWorkshops as $workshop)
                            <label x-show="presetVisible(@js($workshop))" class="flex h-10 cursor-pointer items-center gap-2.5 border px-[11px] text-[13px] leading-[18px] text-firda-ink" :class="selectedPresets.includes(@js($workshop)) ? 'border-firda-primary bg-firda-mist font-semibold' : 'border-firda-line bg-white font-medium'">
                                <input type="checkbox" value="{{ $workshop }}" x-model="selectedPresets" @change="syncSelected(); if (selected.length > 0) previewVisible = true" class="sr-only">
                                <span class="grid h-[17px] w-[17px] shrink-0 place-items-center border" :class="selectedPresets.includes(@js($workshop)) ? 'border-firda-primary bg-firda-primary text-white' : 'border-firda-stroke bg-white'">
                                    <svg x-cloak x-show="selectedPresets.includes(@js($workshop))" class="h-3 w-3" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M2.5 7.2 5.4 10 11.5 3.8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                                <span>{{ $workshop }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="mt-4 border-t border-firda-line pt-4">
                        <h3 class="text-[13px] font-semibold leading-[19px] text-firda-ink">Eigen workshop</h3>
                        <p class="mt-0.5 text-[13px] leading-[18px] text-firda-muted">Voeg een eigen workshopnaam toe, naast de vijf vaste workshops. Je kunt de naam later aanpassen of de workshop verwijderen.</p>
                        <div class="mt-3 flex flex-col gap-2">
                            <template x-for="item in custom" :key="item.key">
                                <div class="flex flex-wrap items-center gap-2 border px-3 py-2" :class="item.included ? 'border-firda-primary bg-firda-mist' : 'border-firda-line bg-white'">
                                    <label class="sr-only" :for="`custom-workshop-${item.key}`">Workshopnaam</label>
                                    <input :id="`custom-workshop-${item.key}`" type="text" maxlength="255" autocomplete="off" x-model="item.name" @input="syncCustomName(item)" @blur="commitCustomName(item)" @keydown.enter.prevent="commitCustomName(item)" class="h-10 min-w-[180px] flex-1 px-3" :class="textMessage(item) ? 'border-firda-danger' : ''" :aria-invalid="textMessage(item) ? 'true' : 'false'" :aria-label="`Workshopnaam ${item.name}`">
                                    <p class="basis-full text-[12px] font-medium text-firda-danger" x-cloak x-show="textMessage(item)" x-text="textMessage(item)"></p>
                                    <button type="button" class="btn-secondary" x-show="!item.included" @click="includeCustom(item)">Toevoegen</button>
                                    <button type="button" class="btn-danger" @click="removeCustom(item)" :aria-label="`Verwijder workshop ${item.name}`">Verwijderen</button>
                                </div>
                            </template>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <label class="sr-only" for="new-workshop-name">Nieuwe workshopnaam</label>
                            <input id="new-workshop-name" type="text" maxlength="255" autocomplete="off" x-model="newWorkshopName" @keydown.enter.prevent="addCustom()" placeholder="Naam van een eigen workshop" class="h-10 min-w-[220px] flex-1 px-3">
                            <button type="button" class="btn-secondary" @click="addCustom()">Workshop toevoegen</button>
                        </div>
                        <p class="mt-2 text-[13px] font-medium text-firda-danger" x-cloak x-show="workshopNotice" x-text="workshopNotice" role="alert"></p>
                    </div>
                    @if ($workshopMessages !== [])
                        <div role="alert" class="alert-error mt-3">
                            <ul class="space-y-1">
                                @foreach ($workshopMessages as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </section>

                <section class="border-t border-firda-line px-[23px] py-[17px]" x-show="selected.length > 0" x-cloak>
                    <div class="mb-4 flex items-start gap-3">
                        <span class="grid h-[34px] w-[34px] shrink-0 place-items-center bg-firda-mist text-firda-primary" aria-hidden="true">
                            <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M7 8h10M7 12h6M7 16h8"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M5 5h14v14H5z"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-[16px] font-semibold leading-[22px] text-firda-ink">Antwoordopties</h2>
                            <p class="mt-0.5 text-[13px] leading-[18px] text-firda-muted">Stel per gekoppelde workshop in welke antwoorden bezoekers kunnen kiezen. Minimaal twee opties per workshop.</p>
                        </div>
                        <span class="text-[11px] font-semibold text-firda-muted">03</span>
                    </div>
                    @if ($answerMessages !== [])
                        <div role="alert" class="alert-error mb-3">
                            <ul class="space-y-1">
                                @foreach ($answerMessages as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="flex flex-col gap-6">
                        <template x-for="(row, index) in submitted" :key="row.key">
                            <div>
                                <input type="hidden" :name="`workshops[${index}][id]`" :value="row.id ?? ''">
                                <input type="hidden" :name="`workshops[${index}][text]`" :value="row.text">
                                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-[13px] font-semibold leading-[19px] text-firda-ink" x-text="row.text"></p>
                                    <button type="button" class="btn-secondary" @click="addOption(row)">+ Optie toevoegen</button>
                                </div>
                                <p class="mb-2 text-[13px] font-medium text-firda-danger" x-cloak x-show="textMessage(row) || workshopAnswerMessage(index)" x-text="textMessage(row) || workshopAnswerMessage(index)"></p>
                                <div class="grid gap-2 lg:grid-cols-2">
                                    <template x-for="(option, optionIndex) in row.options" :key="option.key">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="grid h-[34px] w-[23px] shrink-0 place-items-center bg-firda-mist text-[12px] font-semibold text-firda-primary" x-text="optionIndex + 1"></span>
                                            <input type="hidden" :name="`workshops[${index}][answer_options][${optionIndex}][id]`" :value="option.id ?? ''">
                                            <input type="text" maxlength="255" required :name="`workshops[${index}][answer_options][${optionIndex}][text]`" x-model="option.text" class="h-[34px] min-w-0 flex-1 px-3" :class="optionMessage(index, optionIndex) ? 'border-firda-danger' : ''" :aria-invalid="optionMessage(index, optionIndex) ? 'true' : 'false'" :aria-label="`Antwoordoptie ${optionIndex + 1} voor ${row.text}`">
                                            <button type="button" class="grid h-[34px] w-[30px] place-items-center border border-firda-line bg-firda-mist text-firda-primary disabled:opacity-40" @click="moveOption(row, optionIndex, -1)" :disabled="optionIndex === 0" :aria-label="`Verplaats optie ${optionIndex + 1} omhoog`">
                                                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M8 12V4m0 0L4.5 7.5M8 4l3.5 3.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            </button>
                                            <button type="button" class="grid h-[34px] w-[30px] place-items-center border border-firda-stroke bg-white text-firda-primary disabled:opacity-40" @click="moveOption(row, optionIndex, 1)" :disabled="optionIndex === row.options.length - 1" :aria-label="`Verplaats optie ${optionIndex + 1} omlaag`">
                                                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M8 4v8m0 0 3.5-3.5M8 12 4.5 8.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            </button>
                                            <button type="button" class="grid h-[34px] w-[30px] place-items-center border border-firda-stroke bg-white text-firda-danger disabled:opacity-40" @click="removeOption(row, optionIndex)" :disabled="row.options.length <= 2" :aria-label="`Verwijder optie ${optionIndex + 1}`">
                                                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3.5 4.5h9M6 4.5V3.2h4v1.3M4.5 4.5l.6 8.2h5.8l.6-8.2" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            </button>
                                            <p class="basis-full text-[12px] font-medium text-firda-danger" x-cloak x-show="optionMessage(index, optionIndex)" x-text="optionMessage(index, optionIndex)"></p>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                    <p class="mt-3 text-[12px] leading-4 text-firda-muted">Bezoekers zien de opties in de genummerde volgorde, alleen voor de workshop die ze kiezen.</p>
                </section>

                <section class="border-t border-firda-line px-[23px] py-[17px]">
                    <div class="mb-4 flex items-start gap-3">
                        <span class="grid h-[34px] w-[34px] shrink-0 place-items-center bg-firda-mist text-firda-primary" aria-hidden="true">
                            <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M10 13.5a4 4 0 0 0 5.7 0l3.5-3.5a4 4 0 0 0-5.7-5.7l-2 2"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M14 10.5a4 4 0 0 0-5.7 0l-3.5 3.5a4 4 0 0 0 5.7 5.7l2-2"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-[16px] font-semibold leading-[22px] text-firda-ink">iPad-koppeling</h2>
                            <p class="mt-0.5 text-[13px] leading-[18px] text-firda-muted">Elke iPad-instantie krijgt een unieke koppelcode waarmee een iPad verbonden kan worden.</p>
                        </div>
                        <span class="text-[11px] font-semibold text-firda-muted">04</span>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3.5 border-l-4 border-[#95cdea] bg-firda-sky px-[13px] py-2.5" x-show="!previewVisible && {{ $isEditing ? 'false' : 'true' }}">
                        <div>
                            <p class="text-[14px] font-semibold leading-[19px] text-firda-primary">Koppelcode na aanmaken</p>
                            <p class="text-[12px] leading-[17px] text-firda-muted">Bekijk een voorbeeld. De definitieve code wordt aangemaakt bij bevestiging.</p>
                        </div>
                        <button type="button" @click="previewVisible = true" class="btn-secondary gap-2 text-firda-primary">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="8" cy="15" r="3" stroke-width="1.7"/><path stroke-linecap="round" stroke-width="1.7" d="M10.2 13.2 19 4.5m0 0h-3.5M19 4.5v3.5"/></svg>
                            Genereer koppelcode
                        </button>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3.5 border-l-4 px-[13px] py-2.5" :class="@js((bool) $ipadInstance) ? 'border-firda-primary bg-firda-mist' : 'border-[#95cdea] bg-firda-sky'" x-show="previewVisible || {{ $isEditing ? 'true' : 'false' }}" x-cloak>
                        <div>
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="font-mono font-semibold tracking-[0.7px] text-firda-ink {{ $ipadInstance ? 'text-[24px] leading-[31px] tracking-[1.2px]' : 'text-[19px] leading-[25px]' }}">{{ $ipadInstance?->pairing_code ?? $previewCode }}</span>
                                @unless ($ipadInstance)
                                    <span class="bg-firda-alert px-1.5 py-0.5 text-[9px] font-semibold leading-[13px] text-firda-primary">VOORBEELD</span>
                                @endunless
                            </p>
                            <p class="text-[12px] leading-[17px] text-firda-muted">{{ $ipadInstance ? 'Definitieve koppelcode voor deze instantie.' : 'Nog niet geldig. De definitieve code wordt aangemaakt bij bevestiging.' }}</p>
                        </div>
                        @unless ($ipadInstance)
                            <x-copy-button :text="$previewCode" label="Kopieer voorbeeld" />
                        @else
                            <x-copy-button :text="$ipadInstance->pairing_code" />
                        @endunless
                    </div>
                    <p class="mt-3 flex items-start gap-2 text-[12px] leading-[17px] text-firda-muted">
                        <svg class="mt-px h-[15px] w-[15px] shrink-0" viewBox="0 0 16 16" fill="none" aria-hidden="true"><circle cx="8" cy="8" r="6.2" stroke="currentColor" stroke-width="1.3"/><path stroke="currentColor" stroke-width="1.3" d="M8 7.2V11M8 5.2h.01"/></svg>
                        Voer de definitieve koppelcode in op de iPad om deze te verbinden.
                    </p>
                </section>

                <footer class="flex flex-wrap items-center justify-between gap-4 border-t border-firda-line bg-firda-mist px-[23px] py-3.5">
                    <p class="text-[12px] leading-[18px] text-firda-muted"><span class="text-firda-danger">*</span> Verplichte velden</p>
                    <div class="ml-auto flex gap-2">
                        <a href="{{ $isEditing ? route('ipad-instances.show', $ipadInstance) : route('ipad-instances.index') }}" class="btn-secondary">Annuleren</a>
                        <button type="button" @click="confirm = true" class="btn-primary">{{ $isEditing ? 'Wijzigingen opslaan' : 'iPad-instantie aanmaken' }}</button>
                    </div>
                </footer>
            </form>
        </main>

        <div x-cloak x-show="confirm" class="fixed inset-0 z-50 flex items-center justify-center bg-firda-sidebar/55 p-4" @keydown.escape.window="confirm = false" @click.self="confirm = false">
            <section role="dialog" aria-modal="true" aria-labelledby="confirm-title" class="w-full max-w-[492px] border border-firda-line bg-white">
                <div class="flex flex-col gap-4 px-6 py-[23px]">
                    <div class="flex items-center justify-between">
                        <span class="grid h-12 w-12 place-items-center bg-firda-mist text-firda-primary" aria-hidden="true">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><rect x="6" y="3" width="12" height="18" stroke-width="1.6"/><path stroke-width="1.6" d="M10 18h4"/></svg>
                        </span>
                        <button type="button" aria-label="Sluiten" @click="confirm = false" class="grid h-8 w-8 place-items-center border border-firda-stroke bg-firda-mist text-firda-ink">
                            <svg class="h-[17px] w-[17px]" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                        </button>
                    </div>
                    <div>
                        <h2 id="confirm-title" class="font-serif text-[27px] font-normal leading-[31px] tracking-[-0.55px] text-firda-ink">{{ $isEditing ? 'Wijzigingen opslaan?' : 'iPad-instantie aanmaken?' }}</h2>
                        <p class="mt-1.5 text-[14px] font-light leading-[21px] text-firda-muted">{{ $isEditing ? 'Weet je zeker dat je de gegevens van deze iPad-instantie wilt bijwerken?' : 'Weet je zeker dat je deze iPad-instantie wilt aanmaken met de geselecteerde workshops?' }}</p>
                    </div>
                    <div class="flex flex-col gap-2.5 border border-firda-line bg-firda-mist px-[13px] py-3">
                        <div>
                            <p class="text-[11px] font-semibold leading-4 text-firda-muted">Naam van de instantie</p>
                            <p class="text-[15px] font-semibold leading-[21px] text-firda-ink" x-text="document.getElementById('name').value || '—'"></p>
                        </div>
                        <div>
                            <p class="text-[11px] font-semibold leading-4 text-firda-muted">Geselecteerde workshops</p>
                            <template x-for="workshop in selected" :key="workshop">
                                <p class="mt-1 flex items-center gap-[7px] text-[13px] font-medium leading-[18px] text-firda-ink">
                                    <svg class="h-3.5 w-3.5 text-firda-primary" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M2.5 7.2 5.4 10 11.5 3.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    <span x-text="workshop"></span>
                                </p>
                            </template>
                            <p x-show="selected.length === 0" class="mt-1 text-[13px] font-medium text-firda-danger">Selecteer minimaal één workshop.</p>
                        </div>
                    </div>
                </div>
                <footer class="flex justify-end gap-[9px] border-t border-firda-line bg-firda-mist px-6 py-[15px]">
                    <button type="button" @click="confirm = false" class="btn-secondary">Terug</button>
                    <button type="submit" form="instance-form" class="btn-primary">Bevestigen</button>
                </footer>
            </section>
        </div>

        @if ($createdInstance)
            <div x-data="{ open: true }" x-cloak x-show="open" class="fixed inset-0 z-50 flex items-center justify-center bg-firda-sidebar/55 p-4" @keydown.escape.window="open = false">
                <section role="dialog" aria-modal="true" aria-labelledby="created-title" class="w-full max-w-[552px] border border-firda-line bg-white">
                    <div class="flex flex-col gap-4 px-6 py-[23px]">
                        <span class="grid h-12 w-12 place-items-center bg-firda-mist text-firda-primary" aria-hidden="true">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none"><path d="M5 12.5 9.2 17 19 7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                        <div>
                            <h2 id="created-title" class="font-serif text-[26px] font-normal leading-[31px] tracking-[-0.55px] text-firda-ink">iPad-instantie succesvol aangemaakt!</h2>
                            <p class="mt-1.5 text-[14px] font-light leading-[21px] text-firda-muted">Voer de koppelcode in op de iPad om deze met de instantie te verbinden.</p>
                        </div>
                        <div class="flex flex-col gap-2.5 border border-firda-line bg-firda-mist px-[13px] py-3">
                            <div>
                                <p class="text-[11px] font-semibold leading-4 text-firda-muted">Naam van de instantie</p>
                                <p class="text-[15px] font-semibold leading-[21px] text-firda-ink">{{ $createdInstance->name }}</p>
                            </div>
                            <div>
                                <p class="text-[11px] font-semibold leading-4 text-firda-muted">Geselecteerde workshops</p>
                                @foreach ($createdInstance->workshopOptions as $workshop)
                                    <p class="mt-1 flex items-center gap-[7px] text-[13px] font-medium leading-[18px] text-firda-ink">
                                        <svg class="h-3.5 w-3.5 text-firda-primary" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M2.5 7.2 5.4 10 11.5 3.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        {{ $workshop->text }}
                                    </p>
                                @endforeach
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 border-l-4 border-firda-primary bg-firda-mist px-[13px] py-3">
                            <div>
                                <p class="text-[10px] font-semibold tracking-[1.2px] text-firda-primary">KOPPELCODE</p>
                                <p class="font-mono text-[24px] font-semibold leading-[31px] tracking-[1.2px] text-firda-ink">{{ $createdInstance->pairing_code }}</p>
                            </div>
                            <x-copy-button :text="$createdInstance->pairing_code" />
                        </div>
                    </div>
                    <footer class="flex flex-wrap justify-end gap-[9px] border-t border-firda-line bg-firda-mist px-6 py-[15px]">
                        <a href="{{ route('ipad-instances.index') }}" class="btn-secondary">Terug naar overzicht</a>
                        <a href="{{ route('ipad-instances.show', $createdInstance) }}" class="btn-primary">Bekijk instantie</a>
                    </footer>
                </section>
            </div>
        @endif
    </div>
</x-app-layout>
