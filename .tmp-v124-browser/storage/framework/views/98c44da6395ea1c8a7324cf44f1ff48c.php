<div class="transfer-page">
    <?php ($stepLabels = $mode === 'import' ? ['Choose Data & File', 'Map Fields', 'Configure Rules', 'Validate & Run'] : ['Choose Data & Format', 'Select Fields', 'Review & Configure', 'Preview & Export']); ?>
    <?php ($stepSubtitles = $mode === 'import' ? ['Select a module and upload your CSV', 'Match source columns to fields', 'Review add-only import behavior', 'Check rows before saving'] : ['Select records and scope', 'Choose columns and order', 'Confirm filters and file name', 'Preview records and generate CSV']); ?>
    <?php ($moduleFields = $module['fields']); ?>

    <section class="transfer-page-heading">
        <div class="transfer-heading-copy">
            <div class="eyebrow">Administration / Data Management</div>
            <h1 class="page-title">Import &amp; Export Wizard</h1>
            <p class="page-description">Transfer workspace records with guided field mapping, a server-side dry run, and a permission-scoped audit trail.</p>
        </div>
        <div class="transfer-mode-switch" role="tablist" aria-label="Transfer mode">
            <button type="button" role="tab" aria-selected="<?php echo e($mode === 'import' ? 'true' : 'false'); ?>" class="transfer-mode-tab <?php echo e($mode === 'import' ? 'is-active' : ''); ?>" wire:click="changeMode('import')" wire:confirm="Switching transfer mode clears the current wizard. Continue?">
                <span aria-hidden="true">↑</span> Import Data
            </button>
            <button type="button" role="tab" aria-selected="<?php echo e($mode === 'export' ? 'true' : 'false'); ?>" class="transfer-mode-tab <?php echo e($mode === 'export' ? 'is-active' : ''); ?>" wire:click="changeMode('export')" wire:confirm="Switching transfer mode clears the current wizard. Continue?">
                <span aria-hidden="true">↓</span> Export Data
            </button>
        </div>
    </section>

    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($notice): ?><div class="notice <?php echo e($noticeTone === 'warning' ? 'notice-warning' : ($noticeTone === 'success' ? 'notice-success' : '')); ?> transfer-notice" role="status"><?php echo e($notice); ?></div><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(!$migrationReady): ?>
        <section class="transfer-card transfer-migration" aria-labelledby="transfer-migration-title">
            <div class="transfer-inline-icon" aria-hidden="true">↻</div>
            <div><h2 id="transfer-migration-title">Transfer history setup required</h2><p>Apply the additive data-transfer history migration before running an import or export. Existing workspace records are not changed by this migration.</p></div>
            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('administration.system.manage')): ?><button type="button" class="button button-primary" wire:click="applyPendingMigrations" wire:loading.attr="disabled" wire:confirm="Apply pending application migrations to the configured database?">Apply pending migration</button><?php else: ?><span class="help-text">Ask an administrator with system-management permission to complete setup.</span><?php endif; ?>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php $__errorArgs = ['migration'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="field-error" role="alert"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
        </section>
    <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

    <nav class="transfer-stepper" aria-label="Wizard progress">
        <ol>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $stepLabels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                <?php ($stepNumber = $index + 1); ?>
                <?php ($stepState = $stepNumber < $step ? 'is-complete' : ($stepNumber === $step ? 'is-current' : 'is-upcoming')); ?>
                <li class="transfer-step <?php echo e($stepState); ?>" aria-current="<?php echo e($stepNumber === $step ? 'step' : 'false'); ?>">
                    <span class="transfer-step-number"><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($stepNumber < $step): ?><span aria-hidden="true">✓</span><?php else: ?><?php echo e($stepNumber); ?><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></span>
                    <span class="transfer-step-copy"><strong><?php echo e($label); ?></strong><small><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($stepNumber < $step): ?>Complete <?php elseif($stepNumber === $step): ?>Current step <?php else: ?><?php echo e($stepSubtitles[$index]); ?><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></small></span>
                </li>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
        </ol>
    </nav>

    <section class="transfer-card transfer-workspace" aria-labelledby="transfer-step-title">
        <div class="transfer-workspace-heading">
            <div>
                <div class="eyebrow">Step <?php echo e($step); ?> of 4</div>
                <h2 id="transfer-step-title">
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'import'): ?>
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php switch($step):
                            case (1): ?> Choose data &amp; file <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?><?php break; ?>
                            <?php case (2): ?> Map spreadsheet fields <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?><?php break; ?>
                            <?php case (3): ?> Configure import rules <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?><?php break; ?>
                            <?php default: ?> Validate &amp; run import
                        <?php endswitch; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php else: ?>
                        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php switch($step):
                            case (1): ?> Choose data &amp; format <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?><?php break; ?>
                            <?php case (2): ?> Select export fields <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?><?php break; ?>
                            <?php case (3): ?> Review &amp; configure <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?><?php break; ?>
                            <?php default: ?> Preview &amp; export
                        <?php endswitch; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                </h2>
                <p class="help-text"><?php echo e($mode === 'import' ? $module['description'] : 'Choose a supported dataset and export only fields visible to your account.'); ?></p>
            </div>
            <span class="transfer-selected-pill"><span aria-hidden="true">✓</span><?php echo e($module['name']); ?> selected</span>
        </div>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'import' && $step === 1): ?>
            <section class="transfer-section" aria-labelledby="module-picker-title">
                <div class="transfer-section-title"><div><h3 id="module-picker-title">Choose a data module</h3><p>Select the records that this CSV should add. Existing matching records are skipped.</p></div></div>
                <div class="transfer-module-grid">
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $visibleModules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                        <?php ($isSelected = $moduleKey === $key); ?>
                        <?php ($fieldKeys = $option['importFields']); ?>
                        <button type="button" <?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::$currentLoop['key'] = 'import-module-'.e($key).''; ?>wire:key="import-module-<?php echo e($key); ?>" wire:click="selectModule('<?php echo e($key); ?>')" class="transfer-module-card <?php echo e($isSelected ? 'is-selected' : ''); ?>" aria-pressed="<?php echo e($isSelected ? 'true' : 'false'); ?>">
                            <div class="transfer-module-top"><span class="transfer-module-icon"><?php if (isset($component)) { $__componentOriginal5c0617e16e87f4004885b7c5176c9430 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal5c0617e16e87f4004885b7c5176c9430 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.data-module-icon','data' => ['name' => $option['icon']]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('data-module-icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($option['icon'])]); ?>
<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::processComponentKey($component); ?>

<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal5c0617e16e87f4004885b7c5176c9430)): ?>
<?php $attributes = $__attributesOriginal5c0617e16e87f4004885b7c5176c9430; ?>
<?php unset($__attributesOriginal5c0617e16e87f4004885b7c5176c9430); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal5c0617e16e87f4004885b7c5176c9430)): ?>
<?php $component = $__componentOriginal5c0617e16e87f4004885b7c5176c9430; ?>
<?php unset($__componentOriginal5c0617e16e87f4004885b7c5176c9430); ?>
<?php endif; ?></span><span class="transfer-module-count"><?php echo e(number_format($option['count'])); ?> records</span></div>
                            <span class="transfer-module-name"><?php echo e($option['name']); ?></span>
                            <span class="transfer-module-description"><?php echo e($option['description']); ?></span>
                            <span class="transfer-module-fields"><span>Supported fields</span><strong><?php echo e(collect($fieldKeys)->take(4)->join(', ')); ?></strong></span>
                            <span class="transfer-radio" aria-hidden="true"><?php echo e($isSelected ? '●' : '○'); ?></span>
                        </button>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                </div>
            </section>

            <section class="transfer-section" aria-labelledby="upload-title">
                <div class="transfer-section-title transfer-section-title-row">
                    <div><h3 id="upload-title">Upload a source file</h3><p>CSV only · maximum 10 MB · up to 5,000 non-empty rows. The first row is used for headers by default.</p></div>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($module['sample']): ?><a class="button button-secondary" href="<?php echo e(route($module['sample'])); ?>"><span aria-hidden="true">↓</span> Download sample template</a><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                </div>

                <div class="transfer-dropzone" x-data="{ dragging: false }" x-on:dragover.prevent="dragging = true" x-on:dragleave.prevent="dragging = false" x-on:drop.prevent="dragging = false; if ($event.dataTransfer.files.length) { $refs.csv.files = $event.dataTransfer.files; $refs.csv.dispatchEvent(new Event('change', { bubbles: true })); }" :class="dragging ? 'is-dragging' : ''">
                    <input x-ref="csv" class="sr-only" id="wizard-csv-file" type="file" accept=".csv,text/csv" wire:model="upload" aria-label="Choose CSV file">
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(!$upload): ?>
                        <span class="transfer-upload-icon" aria-hidden="true">↑</span>
                        <strong>Drag and drop your <?php echo e($module['name']); ?> file here</strong>
                        <span class="help-text">CSV with a header row. Choose the header row below if the file has a title or notes above it.</span>
                        <button type="button" class="button button-primary" x-on:click="$refs.csv.click()">Browse computer</button>
                    <?php else: ?>
                        <div class="transfer-file-ready">
                            <span class="transfer-file-icon" aria-hidden="true">▤</span>
                            <div><strong class="transfer-file-name"><?php echo e($upload->getClientOriginalName()); ?></strong><span><?php echo e(number_format($upload->getSize() / 1024, 1)); ?> KB · <?php echo e(number_format($fileRowCount)); ?> non-empty data rows detected</span></div>
                            <span class="transfer-status transfer-status-complete">Ready to map</span>
                            <button type="button" class="button button-quiet button-sm" wire:click="removeUpload">Remove file</button>
                            <button type="button" class="button button-secondary button-sm" x-on:click="$refs.csv.click()">Replace</button>
                        </div>
                    <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <div wire:loading wire:target="upload" class="transfer-loading" role="status">Reading and checking CSV…</div>
                </div>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php $__errorArgs = ['upload'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="field-error" role="alert"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php $__errorArgs = ['headerRow'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="field-error" role="alert"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($upload && $sourceHeaders): ?>
                    <div class="transfer-header-row-control">
                        <label class="field"><span class="field-label">Header row</span><input class="input" type="number" min="1" max="20" wire:model.blur="headerRow"></label>
                        <span class="help-text">Required columns: <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $importFields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><span class="transfer-field-chip <?php echo e($field['required'] ? 'is-required' : ''); ?>"><?php echo e($field['key']); ?><?php echo e($field['required'] ? ' *' : ''); ?></span><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></span>
                    </div>
                <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            </section>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'import' && $step === 2): ?>
            <section class="transfer-section">
                <div class="transfer-section-title transfer-section-title-row">
                    <div><h3>Match source columns to supported fields</h3><p>Automatic matches are suggestions. You can change any destination or ignore a column.</p></div>
                    <button type="button" class="button button-secondary" wire:click="autoMatch">Auto-match fields</button>
                </div>
                <div class="transfer-header-offset"><label class="field"><span class="field-label">Header row</span><input class="input" type="number" min="1" max="20" wire:model.blur="headerRow"></label><span class="help-text">File: <strong><?php echo e($upload?->getClientOriginalName()); ?></strong> · <?php echo e(number_format($fileRowCount)); ?> data rows</span></div>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php $__errorArgs = ['mapping'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="notice notice-warning" role="alert"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                <div class="transfer-table-wrap">
                    <table class="transfer-table">
                        <thead><tr><th scope="col">Source column</th><th scope="col">Sample value</th><th scope="col">Mapping status</th><th scope="col">Destination field</th><th scope="col">Requirement</th></tr></thead>
                        <tbody>
                            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $sourceHeaders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $header): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                                <?php ($destination = $mapping[(string) $index] ?? 'skip'); ?>
                                <?php ($duplicateDestination = $destination !== 'skip' && count(array_filter($mapping, fn ($value) => $value === $destination)) > 1); ?>
                                <?php ($destinationField = collect($importFields)->firstWhere('key', $destination)); ?>
                                <tr <?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::$currentLoop['key'] = 'mapping-'.e($index).''; ?>wire:key="mapping-<?php echo e($index); ?>" class="<?php echo e($duplicateDestination ? 'is-row-warning' : ''); ?>">
                                    <td><strong><?php echo e($header); ?></strong></td><td class="transfer-sample-value"><?php echo e($sampleValues[$index] ?? '—'); ?></td>
                                    <td><span class="transfer-status <?php echo e($destination === 'skip' ? 'transfer-status-warning' : ($duplicateDestination ? 'transfer-status-warning' : 'transfer-status-complete')); ?>"><?php echo e($destination === 'skip' ? 'Unmapped' : ($duplicateDestination ? 'Duplicate target' : 'Matched')); ?></span></td>
                                    <td><select class="select transfer-destination" aria-label="Map <?php echo e($header); ?>" wire:change="mapColumn(<?php echo e($index); ?>, $event.target.value)"><option value="skip" <?php if($destination === 'skip'): echo 'selected'; endif; ?>>Ignore this column</option><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $importFields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><option value="<?php echo e($field['key']); ?>" <?php if($destination === $field['key']): echo 'selected'; endif; ?>><?php echo e($field['label']); ?> (<?php echo e($field['key']); ?>)</option><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></select></td>
                                    <td><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($destinationField): ?><span class="<?php echo e($destinationField['required'] ? 'transfer-required' : 'help-text'); ?>"><?php echo e($destinationField['required'] ? 'Required' : 'Optional'); ?></span><?php else: ?><span class="help-text">Ignored</span><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></td>
                                </tr>
                            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php ($mappedCount = count(array_filter($mapping, fn ($value) => $value !== 'skip'))); ?>
                <div class="transfer-mapping-summary"><span><?php echo e($mappedCount); ?> of <?php echo e(count($sourceHeaders)); ?> source columns mapped</span><span>Required: <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $importFields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($field['required']): ?><?php echo e($field['key']); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(!$loop->last): ?>, <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?> <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?> <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></span></div>
            </section>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'import' && $step === 3): ?>
            <section class="transfer-section">
                <div class="transfer-section-title"><h3>Import behavior</h3><p>Rules are fixed to preserve existing workspace controls. The import will not overwrite records or bypass reviews.</p></div>
                <div class="transfer-rules-grid">
                    <article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Skip existing records</strong><p>Duplicates are detected using the module’s existing unique key. No automatic updates are supported.</p></div></article>
                    <article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Ignore unmapped columns</strong><p>Only fields mapped in Step 2 reach the importer. Other spreadsheet columns are discarded.</p></div></article>
                    <article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Treat blank cells as empty</strong><p>Blank cells become null and follow the existing module validation rules.</p></div></article>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($moduleKey === 'mboq_items'): ?><article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Rate review remains required</strong><p>Rates and approval state cannot be imported. New MBOQ items enter the existing pending-rate review flow.</p></div></article><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($moduleKey === 'users'): ?><article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>New users remain pending</strong><p>The CSV cannot set passwords, Entra identities, roles, or permissions.</p></div></article><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($moduleKey === 'clients'): ?><article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Match client records safely</strong><p>Existing GSTIN values are skipped. Contact data must be a valid JSON array in the contacts_json field.</p></div></article><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(in_array($moduleKey, ['catalog_categories','catalog_units'], true)): ?><article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Reference values stay consistent</strong><p>Imported category slugs and billing unit codes are validated against their current relationships.</p></div></article><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                </div>
                <div class="transfer-policy-note"><strong>Dry-run first.</strong> Continuing to the next step validates the full CSV against the current database without creating or changing records.</div>
            </section>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'import' && $step === 4): ?>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(isset($validationResult['import_result'])): ?>
                <?php ($result = $validationResult['import_result']); ?>
                <section class="transfer-completion" aria-live="polite">
                    <span class="transfer-completion-icon" aria-hidden="true"><?php echo e($result['failed'] ? '!' : '✓'); ?></span>
                    <div><h3><?php echo e($result['failed'] ? 'Import completed with issues' : 'Import complete'); ?></h3><p><?php echo e($upload?->getClientOriginalName()); ?> · <?php echo e(number_format($result['successful'])); ?> imported · <?php echo e(number_format($result['skipped'])); ?> skipped · <?php echo e(number_format($result['failed'])); ?> failed</p></div>
                    <span class="transfer-status <?php echo e($result['failed'] || $result['skipped'] ? 'transfer-status-warning' : 'transfer-status-complete'); ?>"><?php echo e(str_replace('_', ' ', ucfirst($result['status']))); ?></span>
                </section>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($currentRunId): ?><div class="transfer-report-actions"><button type="button" class="button button-secondary" wire:click="downloadHistoryReport(<?php echo e($currentRunId); ?>)">Download import report</button><button type="button" class="button button-primary" wire:click="startAnother">Start another import</button><a class="button button-quiet" href="<?php echo e(route('admin.data-management')); ?>">Return to Data Management</a></div><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            <?php else: ?>
                <?php ($summary = $validationResult); ?>
                <section class="transfer-section">
                    <div class="transfer-section-title transfer-section-title-row"><div><h3>Dry-run validation results</h3><p><?php echo e($upload?->getClientOriginalName()); ?> · no database records have been modified.</p></div><button type="button" class="button button-secondary" wire:click="downloadValidationReport">Download validation error report</button></div>
                    <div class="transfer-stat-grid">
                        <article><span>Total rows</span><strong><?php echo e(number_format($summary['total'] ?? 0)); ?></strong></article>
                        <article class="is-success"><span>Valid</span><strong><?php echo e(number_format($summary['valid'] ?? 0)); ?></strong></article>
                        <article class="is-info"><span>Warnings</span><strong><?php echo e(number_format($summary['warnings'] ?? 0)); ?></strong></article>
                        <article class="is-danger"><span>Invalid</span><strong><?php echo e(number_format($summary['invalid'] ?? 0)); ?></strong></article>
                        <article class="is-warning"><span>Duplicates</span><strong><?php echo e(number_format($summary['duplicates'] ?? 0)); ?></strong></article>
                        <article><span>Eligible to import</span><strong><?php echo e(number_format($summary['eligible'] ?? 0)); ?></strong></article>
                    </div>
                    <div class="transfer-preview-toolbar">
                        <label class="field"><span class="field-label">Search preview</span><input class="input" type="search" wire:model.live.debounce.400ms="previewSearch" placeholder="Search mapped values"></label>
                        <label class="field"><span class="field-label">Filter rows</span><select class="select" wire:model.live="previewFilter"><option value="all">All statuses</option><option value="valid">Valid</option><option value="warning">Warnings</option><option value="duplicate">Duplicates</option><option value="invalid">Invalid</option></select></label>
                        <span class="help-text">Showing up to <?php echo e(count($filteredPreview)); ?> of <?php echo e(number_format($summary['total'] ?? 0)); ?> rows in this preview.</span>
                    </div>
                    <div class="transfer-table-wrap transfer-preview-wrap">
                        <table class="transfer-table"><thead><tr><th scope="col">Row</th><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $importFields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><th scope="col"><?php echo e($field['key']); ?></th><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?><th scope="col">Validation</th><th scope="col">Details</th></tr></thead><tbody>
                            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__empty_1 = true; $__currentLoopData = $filteredPreview; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                                <tr <?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::$currentLoop['key'] = 'preview-row-'.e($row['number']).''; ?>wire:key="preview-row-<?php echo e($row['number']); ?>"><td><?php echo e($row['number']); ?></td><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $importFields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><td><?php echo e($row['data'][$field['key']] ?? '—'); ?></td><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?><td><span class="transfer-status transfer-status-<?php echo e($row['status'] === 'valid' ? 'complete' : ($row['status'] === 'invalid' || $row['status'] === 'duplicate' ? 'danger' : 'warning')); ?>"><?php echo e(ucfirst($row['status'])); ?></span></td><td><?php echo e(implode(' ', $row['errors']) ?: ($row['status'] === 'duplicate' ? 'Matching record already exists.' : ($row['status'] === 'warning' ? 'Unmapped source values will be ignored.' : '—'))); ?></td></tr>
                            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?><tr><td colspan="<?php echo e(count($importFields) + 3); ?>" class="empty-state">No rows match this filter.</td></tr><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                        </tbody></table>
                    </div>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php $__errorArgs = ['import'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="field-error" role="alert"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <div class="transfer-export-confirm">
                        <div><strong><?php echo e(number_format($summary['eligible'] ?? 0)); ?> records are eligible to import</strong><p>Importing adds new records only. Duplicates are skipped and existing records are never overwritten.</p></div>
                        <button type="button" class="button button-primary" wire:click="importValidated" wire:loading.attr="disabled" <?php if(($summary['eligible'] ?? 0) === 0): echo 'disabled'; endif; ?> wire:confirm="Import the validated eligible records now? This will create new workspace records.">
                            <span wire:loading.remove wire:target="importValidated">Confirm import</span><span wire:loading wire:target="importValidated">Importing records…</span>
                        </button>
                    </div>
                </section>
            <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'export' && $step === 1): ?>
            <section class="transfer-section">
                <div class="transfer-section-title"><div><h3>Choose a data module</h3><p>Counts are live database counts scoped to records your account may access.</p></div><span class="transfer-format-pill">CSV export</span></div>
                <div class="transfer-module-grid">
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $visibleModules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                        <?php ($isSelected = $moduleKey === $key); ?>
                        <button type="button" <?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::$currentLoop['key'] = 'export-module-'.e($key).''; ?>wire:key="export-module-<?php echo e($key); ?>" wire:click="selectModule('<?php echo e($key); ?>')" class="transfer-module-card <?php echo e($isSelected ? 'is-selected' : ''); ?>" aria-pressed="<?php echo e($isSelected ? 'true' : 'false'); ?>">
                            <div class="transfer-module-top"><span class="transfer-module-icon"><?php if (isset($component)) { $__componentOriginal5c0617e16e87f4004885b7c5176c9430 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal5c0617e16e87f4004885b7c5176c9430 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.data-module-icon','data' => ['name' => $option['icon']]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('data-module-icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($option['icon'])]); ?>
<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::processComponentKey($component); ?>

<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal5c0617e16e87f4004885b7c5176c9430)): ?>
<?php $attributes = $__attributesOriginal5c0617e16e87f4004885b7c5176c9430; ?>
<?php unset($__attributesOriginal5c0617e16e87f4004885b7c5176c9430); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal5c0617e16e87f4004885b7c5176c9430)): ?>
<?php $component = $__componentOriginal5c0617e16e87f4004885b7c5176c9430; ?>
<?php unset($__componentOriginal5c0617e16e87f4004885b7c5176c9430); ?>
<?php endif; ?></span><span class="transfer-module-count"><?php echo e(number_format($option['count'])); ?> records</span></div>
                            <span class="transfer-module-name"><?php echo e($option['name']); ?></span><span class="transfer-module-description"><?php echo e($option['description']); ?></span>
                            <span class="transfer-module-fields"><span>Available export fields</span><strong><?php echo e(collect(array_keys($option['fields']))->take(4)->join(', ')); ?></strong></span>
                            <span class="transfer-radio" aria-hidden="true"><?php echo e($isSelected ? '●' : '○'); ?></span>
                        </button>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                </div>
                <div class="transfer-export-options">
                    <div class="transfer-format-card"><span class="transfer-module-icon"><?php if (isset($component)) { $__componentOriginal5c0617e16e87f4004885b7c5176c9430 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal5c0617e16e87f4004885b7c5176c9430 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.data-module-icon','data' => ['name' => 'receipt_long']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('data-module-icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'receipt_long']); ?>
<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::processComponentKey($component); ?>

<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal5c0617e16e87f4004885b7c5176c9430)): ?>
<?php $attributes = $__attributesOriginal5c0617e16e87f4004885b7c5176c9430; ?>
<?php unset($__attributesOriginal5c0617e16e87f4004885b7c5176c9430); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal5c0617e16e87f4004885b7c5176c9430)): ?>
<?php $component = $__componentOriginal5c0617e16e87f4004885b7c5176c9430; ?>
<?php unset($__componentOriginal5c0617e16e87f4004885b7c5176c9430); ?>
<?php endif; ?></span><div><strong>CSV format</strong><p>UTF-8 with a byte-order mark. Spreadsheet-formula-leading values are safely escaped.</p></div><span class="transfer-format-pill">Available</span></div>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(in_array($moduleKey, ['mboq_items','catalog_categories','catalog_units','clients'], true)): ?>
                        <label class="field"><span class="field-label">Record scope</span><select class="select" wire:model.live="recordScope"><option value="all">All records</option><option value="active">Active records</option><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(in_array($moduleKey, ['mboq_items','clients'], true)): ?><option value="inactive">Inactive records</option><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?> <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($moduleKey === 'mboq_items'): ?><option value="archived">Archived items</option><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></select></label>
                    <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($moduleKey === 'users'): ?><label class="field"><span class="field-label">Account status</span><select class="select" wire:model.live="recordStatus"><option value="all">All statuses</option><option value="active">Active</option><option value="pending">Pending</option><option value="disabled">Disabled</option></select></label><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($moduleKey === 'saved_quotations'): ?><label class="field"><span class="field-label">Review status</span><select class="select" wire:model.live="recordStatus"><option value="all">All statuses</option><option value="submitted">Submitted</option><option value="approved">Approved</option><option value="returned">Returned</option></select></label><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($moduleKey === 'purchase_orders'): ?><label class="field"><span class="field-label">Received date from</span><input type="date" class="input" wire:model.live="dateFrom"></label><label class="field"><span class="field-label">Received date to</span><input type="date" class="input" wire:model.live="dateTo"></label><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                </div>
            </section>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'export' && $step === 2): ?>
            <section class="transfer-section">
                <div class="transfer-section-title transfer-section-title-row"><div><h3>Select the fields to export</h3><p>Identifier fields stay selected so rows can be traced back to the workspace.</p></div><div class="transfer-actions"><button type="button" class="button button-quiet button-sm" wire:click="selectAllFields">Select all</button><button type="button" class="button button-quiet button-sm" wire:click="deselectOptionalFields">Deselect optional</button><button type="button" class="button button-secondary button-sm" wire:click="restoreDefaultFields">Restore defaults</button></div></div>
                <div class="transfer-field-list">
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $exportFields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $fieldKey): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                        <?php ($field = $moduleFields[$fieldKey]); ?>
                        <?php ($isRequired = in_array($fieldKey, $requiredExportFields, true)); ?>
                        <div class="transfer-field-option" <?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::$currentLoop['key'] = 'export-field-'.e($fieldKey).''; ?>wire:key="export-field-<?php echo e($fieldKey); ?>">
                            <input id="export-field-<?php echo e($fieldKey); ?>" type="checkbox" value="<?php echo e($fieldKey); ?>" wire:model.live="selectedFields" <?php if($isRequired): echo 'disabled'; endif; ?>>
                            <label for="export-field-<?php echo e($fieldKey); ?>"><strong><?php echo e($field['label']); ?></strong><small><?php echo e($fieldKey); ?><?php echo e($isRequired ? ' · identifier' : ''); ?></small></label>
                            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(in_array($fieldKey, $selectedFields, true)): ?><span class="transfer-field-order"><button type="button" aria-label="Move <?php echo e($field['label']); ?> up" wire:click.prevent="reorderField('<?php echo e($fieldKey); ?>','up')">↑</button><button type="button" aria-label="Move <?php echo e($field['label']); ?> down" wire:click.prevent="reorderField('<?php echo e($fieldKey); ?>','down')">↓</button></span><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                        </div>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?>
                </div>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php $__errorArgs = ['selectedFields'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="field-error" role="alert"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            </section>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'export' && $step === 3): ?>
            <section class="transfer-section">
                <div class="transfer-section-title"><h3>Review export settings</h3><p>Review the data scope, fields and output name before previewing records.</p></div>
                <div class="transfer-review-grid">
                    <article><span>Module</span><strong><?php echo e($module['name']); ?></strong></article><article><span>Format</span><strong>CSV (UTF-8)</strong></article>
                    <article><span>Estimated records</span><strong><?php echo e(number_format(app(\App\Services\DataTransferWizardService::class)->count($moduleKey, auth()->user(), $exportFilters()))); ?></strong></article>
                    <article><span>Scope</span><strong><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($moduleKey === 'users'): ?><?php echo e(ucfirst($recordStatus)); ?> accounts <?php elseif(in_array($moduleKey, ['saved_quotations'], true)): ?><?php echo e(ucfirst($recordStatus)); ?> review status <?php elseif($moduleKey === 'purchase_orders'): ?><?php echo e($dateFrom ?: 'Any date'); ?> → <?php echo e($dateTo ?: 'Any date'); ?> <?php else: ?><?php echo e(ucfirst($recordScope)); ?> records <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></strong></article>
                </div>
                <div class="transfer-selected-fields"><strong>Selected fields (<?php echo e(count($selectedFields)); ?>)</strong><div><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $selectedFields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><span class="transfer-field-chip"><?php echo e($moduleFields[$field]['label'] ?? $field); ?></span><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></div></div>
                <label class="field transfer-filename"><span class="field-label">File name</span><input class="input" type="text" maxlength="120" wire:model="exportFileName"><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php $__errorArgs = ['exportFileName'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><span class="field-error"><?php echo e($message); ?></span><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></label>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php $__errorArgs = ['dateTo'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="field-error" role="alert"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            </section>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'export' && $step === 4): ?>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($currentRunId && $selectedHistoryId === $currentRunId): ?>
                <?php ($completedExport = \App\Models\DataTransferRun::query()->find($currentRunId)); ?>
                <section class="transfer-completion" aria-live="polite"><span class="transfer-completion-icon" aria-hidden="true">✓</span><div><h3>Export complete</h3><p><?php echo e(number_format($completedExport?->successful_records ?? 0)); ?> rows · <?php echo e($completedExport?->file_name); ?></p></div><span class="transfer-status transfer-status-complete">Completed</span></section>
                <div class="transfer-report-actions"><button type="button" class="button button-primary" wire:click="downloadExport(<?php echo e($currentRunId); ?>)">Download CSV</button><button type="button" class="button button-secondary" wire:click="startAnother">Start another export</button><a class="button button-quiet" href="<?php echo e(route('admin.data-management')); ?>">Return to Data Management</a></div>
            <?php else: ?>
                <section class="transfer-section">
                    <div class="transfer-section-title"><div><h3>Preview filtered records</h3><p>Previewing <?php echo e(min(5, $validationResult['export_count'] ?? 0)); ?> of <?php echo e(number_format($validationResult['export_count'] ?? 0)); ?> matching records.</p></div><span class="transfer-format-pill">CSV export</span></div>
                    <div class="transfer-table-wrap transfer-preview-wrap"><table class="transfer-table"><thead><tr><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $selectedFields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><th scope="col"><?php echo e($moduleFields[$field]['label'] ?? $field); ?></th><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></tr></thead><tbody><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__empty_1 = true; $__currentLoopData = $validationResult['export_preview'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><tr <?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::$currentLoop['key'] = 'export-preview-'.e($loop->index).''; ?>wire:key="export-preview-<?php echo e($loop->index); ?>"><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $selectedFields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><td><?php echo e($row[$field] ?? '—'); ?></td><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></tr><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?><tr><td colspan="<?php echo e(max(count($selectedFields), 1)); ?>" class="empty-state">No records match these filters. A header-only CSV can still be exported.</td></tr><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></tbody></table></div>
                    <div class="transfer-export-confirm"><div><strong>Ready to create <?php echo e($exportFileName); ?></strong><p>The export contains only selected fields and records you are authorized to view.</p></div><button type="button" class="button button-primary" wire:click="exportData" wire:loading.attr="disabled"><span wire:loading.remove wire:target="exportData">Generate export</span><span wire:loading wire:target="exportData">Creating secure CSV…</span></button></div>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php $__errorArgs = ['export'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="field-error" role="alert"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                </section>
            <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>

        <footer class="transfer-workspace-footer">
            <span class="transfer-safe-note"><span aria-hidden="true">✓</span><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($mode === 'import'): ?>Dry-run validation happens before any workspace records are written. <?php else: ?> Exports are generated from permission-scoped queries and stored in private application storage. <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></span>
            <div class="transfer-actions">
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($step > 1 && !isset($validationResult['import_result']) && !($mode === 'export' && $currentRunId && $selectedHistoryId === $currentRunId)): ?><button type="button" class="button button-secondary" wire:click="backStep">Back</button><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(!isset($validationResult['import_result']) && !($mode === 'export' && $currentRunId && $selectedHistoryId === $currentRunId)): ?>
                    <button type="button" class="button button-quiet" wire:click="cancelWizard" wire:confirm="Discard the current transfer and its uploaded file?">Cancel</button>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($step < 4): ?><button type="button" class="button button-primary" wire:click="continueStep" wire:loading.attr="disabled" wire:target="continueStep,upload"><span wire:loading.remove wire:target="continueStep"><?php echo e($step === 3 && $mode === 'import' ? 'Validate all rows' : 'Continue'); ?></span><span wire:loading wire:target="continueStep"><?php echo e($mode === 'import' && $step === 3 ? 'Validating rows…' : 'Loading…'); ?></span><span aria-hidden="true">→</span></button><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            </div>
        </footer>
    </section>

    <section class="transfer-history" aria-labelledby="transfer-history-title">
        <div class="transfer-history-heading"><div><h2 id="transfer-history-title">Recent Transfers</h2><p>Completed and failed transfers are recorded here with their actor, counts and results.</p></div><a class="transfer-history-link" href="#transfer-history-title">View all transfers · <?php echo e(number_format($history instanceof \Illuminate\Pagination\LengthAwarePaginator ? $history->total() : 0)); ?></a></div>
        <div class="transfer-history-filters">
            <label class="field"><span class="field-label">Search file name</span><input class="input" type="search" wire:model.live.debounce.350ms="historySearch" wire:change="updateHistoryFilters" placeholder="Search transfers"></label>
            <label class="field"><span class="field-label">Direction</span><select class="select" wire:model.live="historyDirection" wire:change="updateHistoryFilters"><option value="all">All directions</option><option value="import">Import</option><option value="export">Export</option></select></label>
            <label class="field"><span class="field-label">Module</span><select class="select" wire:model.live="historyModule" wire:change="updateHistoryFilters"><option value="all">All modules</option><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $modules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><option value="<?php echo e($key); ?>"><?php echo e($option['name']); ?></option><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></select></label>
        </div>
        <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($migrationReady): ?>
            <div class="transfer-table-wrap"><table class="transfer-table transfer-history-table"><thead><tr><th>File name</th><th>Direction</th><th>Module</th><th class="text-right">Total</th><th class="text-right">Succeeded</th><th>Skipped / failed</th><th>Status</th><th>Performed by</th><th>Date &amp; time</th><th>Actions</th></tr></thead><tbody>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__empty_1 = true; $__currentLoopData = $history; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $run): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?>
                    <?php ($statusTone = $run->status === 'completed' ? 'complete' : (in_array($run->status, ['completed_with_warnings','processing','validated'], true) ? 'warning' : 'danger')); ?>
                    <tr <?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::$currentLoop['key'] = 'transfer-run-'.e($run->id).''; ?>wire:key="transfer-run-<?php echo e($run->id); ?>"><td class="transfer-filename-cell"><?php echo e($run->file_name); ?></td><td><?php echo e(ucfirst($run->direction)); ?></td><td><?php echo e($modules[$run->module_key]['name'] ?? $run->module_key); ?></td><td class="text-right"><?php echo e(number_format($run->total_records)); ?></td><td class="text-right"><?php echo e(number_format($run->successful_records)); ?></td><td><?php echo e(number_format($run->skipped_records)); ?> skipped · <?php echo e(number_format($run->failed_records)); ?> failed</td><td><span class="transfer-status transfer-status-<?php echo e($statusTone); ?>"><?php echo e(str_replace('_', ' ', ucfirst($run->status))); ?></span></td><td><?php echo e($run->performer?->name ?? '—'); ?></td><td><?php echo e($run->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A')); ?></td><td><div class="transfer-row-actions"><button type="button" class="button button-quiet button-sm" wire:click="viewTransfer(<?php echo e($run->id); ?>)">Details</button><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($run->direction === 'export'): ?><button type="button" class="button button-quiet button-sm" wire:click="downloadExport(<?php echo e($run->id); ?>)">Download</button><?php elseif(($run->report['errors'] ?? []) !== []): ?><button type="button" class="button button-quiet button-sm" wire:click="downloadHistoryReport(<?php echo e($run->id); ?>)">Report</button><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?></div></td></tr>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?><tr><td colspan="10" class="empty-state">No transfers have been recorded yet. Completed and failed imports and exports will appear here.</td></tr><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            </tbody></table></div>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($history instanceof \Illuminate\Pagination\LengthAwarePaginator && $history->hasPages()): ?><div class="transfer-pagination"><?php echo e($history->links()); ?></div><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
        <?php else: ?>
            <div class="empty-state">Transfer history will appear here after the additive history migration is applied.</div>
        <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
    </section>

    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($selectedRun): ?>
        <div class="transfer-modal-backdrop" wire:click.self="closeTransferDetails">
            <section class="transfer-modal" role="dialog" aria-modal="true" aria-labelledby="transfer-detail-title">
                <header><div><div class="eyebrow">Transfer detail</div><h2 id="transfer-detail-title"><?php echo e($selectedRun->file_name); ?></h2></div><button type="button" class="transfer-modal-close" wire:click="closeTransferDetails" aria-label="Close transfer details">×</button></header>
                <dl><div><dt>Direction</dt><dd><?php echo e(ucfirst($selectedRun->direction)); ?></dd></div><div><dt>Module</dt><dd><?php echo e($modules[$selectedRun->module_key]['name'] ?? $selectedRun->module_key); ?></dd></div><div><dt>Status</dt><dd><?php echo e(str_replace('_', ' ', ucfirst($selectedRun->status))); ?></dd></div><div><dt>Records</dt><dd><?php echo e(number_format($selectedRun->total_records)); ?> total · <?php echo e(number_format($selectedRun->successful_records)); ?> succeeded · <?php echo e(number_format($selectedRun->skipped_records)); ?> skipped · <?php echo e(number_format($selectedRun->failed_records)); ?> failed</dd></div><div><dt>Performed by</dt><dd><?php echo e($selectedRun->performer?->name ?? '—'); ?></dd></div><div><dt>Completed</dt><dd><?php echo e($selectedRun->completed_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') ?? '—'); ?></dd></div></dl>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(($selectedRun->report['errors'] ?? []) !== []): ?><div class="transfer-detail-errors"><strong>Result details</strong><ul><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?><?php endif; ?><?php $__currentLoopData = $selectedRun->report['errors']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?><?php endif; ?><li>Row <?php echo e($error['row'] ?? '—'); ?>: <?php echo e(implode(' ', $error['errors'] ?? [$error['message'] ?? 'Transfer issue.'])); ?></li><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?><?php endif; ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?><?php endif; ?></ul></div><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if($selectedRun->direction === 'export'): ?><button type="button" class="button button-primary" wire:click="downloadExport(<?php echo e($selectedRun->id); ?>)">Download CSV</button><?php elseif(($selectedRun->report['errors'] ?? []) !== []): ?><button type="button" class="button button-secondary" wire:click="downloadHistoryReport(<?php echo e($selectedRun->id); ?>)">Download report</button><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            </section>
        </div>
    <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
</div>
<?php /**PATH E:\Codex Applications\elite-v1.2\.tmp-v124-browser\resources\views/livewire/admin/data-management.blade.php ENDPATH**/ ?>