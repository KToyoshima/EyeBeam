<script setup lang="ts">
import type { CodeChanges } from '../useCodeChanges';
import FileComparison from './FileComparison.vue';

const { codeChanges } = defineProps<{ codeChanges: CodeChanges }>();
const { codePreview, databasePreview, isBusy, openedStep, problem, successMessage, writesImmediately } = codeChanges;
</script>

<template>
    <aside class="changes-panel" aria-label="Changes">
        <header>
            <h2>{{ openedStep === 'code' ? 'Write to code' : 'Update database' }}</h2>
            <button type="button" class="remove-button" aria-label="Close the changes" @click="codeChanges.close()">&times;</button>
        </header>

        <p v-if="successMessage" class="success-message" role="status">{{ successMessage }}</p>
        <p v-if="problem" class="is-not-met" role="alert">{{ problem }}</p>

        <template v-if="openedStep === 'code'">
            <p v-if="isBusy && !codePreview" class="quiet-text">Preparing the changes...</p>
            <template v-if="codePreview">
                <p class="quiet-text">These files in your project will change. Your database stays as it is until the next step.</p>
                <p v-for="note in codePreview.notes" :key="note" class="is-not-met">To do by hand: {{ note }}</p>
                <div class="field-row">
                    <button type="button" class="main-button" :disabled="isBusy" @click="codeChanges.writeCode()">{{ isBusy ? 'Writing...' : 'Write to code' }}</button>
                    <button type="button" :disabled="isBusy" @click="codeChanges.close()">Cancel</button>
                </div>
                <label class="inline-label">
                    <input v-model="writesImmediately" type="checkbox">
                    Write changes immediately: skip this preview when I save a draft
                </label>
                <FileComparison v-for="file in codePreview.files" :key="file.path" :file="file" />
            </template>
            <button v-else-if="!isBusy" type="button" @click="codeChanges.openCode()">Look at the changes again</button>
        </template>

        <template v-else>
            <p v-if="isBusy && !databasePreview" class="quiet-text">Trying your new migrations in the simulation database...</p>
            <template v-if="databasePreview">
                <p v-if="databasePreview.migrationNames.length === 0" class="quiet-text">There are no new migrations to run.</p>
                <template v-else>
                    <p class="quiet-text">These migrations have not run yet. This changes the database that your project uses.</p>
                    <p v-if="databasePreview.problem" class="is-not-met">The SQL cannot be shown. {{ databasePreview.problem }}</p>
                    <div class="field-row">
                        <button type="button" class="main-button" :disabled="isBusy" @click="codeChanges.updateDatabase()">{{ isBusy ? 'Updating...' : 'Update database' }}</button>
                        <button type="button" :disabled="isBusy" @click="codeChanges.close()">Not now</button>
                    </div>
                    <section v-for="migrationName in databasePreview.migrationNames" :key="migrationName" class="migration-preview">
                        <h3>{{ migrationName }}</h3>
                        <template v-for="migration in databasePreview.migrations.filter((otherMigration) => otherMigration.name === migrationName)" :key="migration.name">
                            <pre v-if="migration.queries.length > 0" tabindex="0"><code>{{ migration.queries.map((query) => `${query};`).join('\n\n') }}</code></pre>
                            <p v-if="migration.error" class="is-not-met">This migration fails: {{ migration.error }}</p>
                        </template>
                    </section>
                </template>
            </template>
            <button v-else-if="!isBusy" type="button" @click="codeChanges.close()">Close</button>
        </template>
    </aside>
</template>
