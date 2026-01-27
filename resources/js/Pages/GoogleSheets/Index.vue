<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ configs: Array });
const showCreate = ref(false);
const previewData = ref(null);
const previewLoading = ref(false);

const form = useForm({
    name: '',
    sheet_id: '',
    sheet_name: '',
    data_type: 'students',
    column_mapping: null,
});

const create = () => {
    form.post(route('google-sheets.store'), {
        onSuccess: () => { showCreate.value = false; form.reset(); },
    });
};

const sync = (id) => {
    router.post(route('google-sheets.sync', id));
};

const preview = async (id) => {
    previewLoading.value = true;
    try {
        const response = await fetch(route('google-sheets.preview', id));
        previewData.value = await response.json();
    } catch (e) {
        previewData.value = { error: 'Failed to fetch preview' };
    }
    previewLoading.value = false;
};

const destroy = (id) => {
    if (confirm('Remove this Google Sheet configuration?')) {
        router.delete(route('google-sheets.destroy', id));
    }
};

const extractSheetId = (url) => {
    const match = url.match(/\/spreadsheets\/d\/([a-zA-Z0-9-_]+)/);
    if (match) form.sheet_id = match[1];
};

const statusColors = {
    pending: 'bg-gray-100 text-gray-600',
    syncing: 'bg-blue-100 text-blue-600',
    success: 'bg-green-100 text-green-700',
    error: 'bg-red-100 text-red-600',
};
</script>

<template>
    <Head title="Google Sheets Integration" />
    <AuthenticatedLayout>
        <template #header>Google Sheets Integration</template>

        <div class="max-w-4xl mx-auto py-6 space-y-6">
            <!-- Instructions -->
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-5">
                <h3 class="font-bold text-blue-800 mb-2">Google Sheets සම්බන්ධ කරන්නේ කෙසේද?</h3>
                <ol class="text-sm text-blue-700 space-y-1 list-decimal ml-4">
                    <li>Google Sheets හි නව Sheet එකක් සාදන්න</li>
                    <li>"Share" ක්ලික් කර <strong>"Anyone with the link can view"</strong> ලෙස සකසන්න</li>
                    <li>Sheet URL එක copy කරන්න</li>
                    <li>පහතින් paste කර data type තෝරන්න</li>
                    <li>"Sync Now" ක්ලික් කර data import කරන්න</li>
                </ol>
            </div>

            <!-- Template Guide -->
            <div class="bg-amber-50 border border-amber-200 rounded-xl p-5">
                <h3 class="font-bold text-amber-800 mb-3">Google Sheet Template (පළමු පේළිය headers විය යුතුයි)</h3>

                <div class="mb-3">
                    <h4 class="text-xs font-bold text-amber-700 uppercase mb-1">Students Sheet - Column Headers:</h4>
                    <div class="bg-white rounded-lg border border-amber-200 p-2 overflow-x-auto">
                        <table class="text-xs">
                            <tr class="font-bold text-amber-800">
                                <td class="px-2 py-1 border">Index Number</td>
                                <td class="px-2 py-1 border">Full Name</td>
                                <td class="px-2 py-1 border">Gender</td>
                                <td class="px-2 py-1 border">Grade</td>
                                <td class="px-2 py-1 border">Class</td>
                                <td class="px-2 py-1 border">Parent Name</td>
                                <td class="px-2 py-1 border">Contact</td>
                                <td class="px-2 py-1 border">Address</td>
                                <td class="px-2 py-1 border">Admission Date</td>
                            </tr>
                            <tr class="text-gray-500 italic">
                                <td class="px-2 py-1 border">STU-00001</td>
                                <td class="px-2 py-1 border">කමල් පෙරේරා</td>
                                <td class="px-2 py-1 border">Male</td>
                                <td class="px-2 py-1 border">6</td>
                                <td class="px-2 py-1 border">6-A</td>
                                <td class="px-2 py-1 border">නිමල් පෙරේරා</td>
                                <td class="px-2 py-1 border">0771234567</td>
                                <td class="px-2 py-1 border">Ampara</td>
                                <td class="px-2 py-1 border">2020-01-15</td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div>
                    <h4 class="text-xs font-bold text-amber-700 uppercase mb-1">Teachers Sheet - Column Headers:</h4>
                    <div class="bg-white rounded-lg border border-amber-200 p-2 overflow-x-auto">
                        <table class="text-xs">
                            <tr class="font-bold text-amber-800">
                                <td class="px-2 py-1 border">Employee ID</td>
                                <td class="px-2 py-1 border">Full Name</td>
                                <td class="px-2 py-1 border">NIC</td>
                                <td class="px-2 py-1 border">Gender</td>
                                <td class="px-2 py-1 border">Phone</td>
                                <td class="px-2 py-1 border">Designation</td>
                                <td class="px-2 py-1 border">Service Grade</td>
                            </tr>
                            <tr class="text-gray-500 italic">
                                <td class="px-2 py-1 border">EMP-0001</td>
                                <td class="px-2 py-1 border">Mr. A. Perera</td>
                                <td class="px-2 py-1 border">901234567V</td>
                                <td class="px-2 py-1 border">Male</td>
                                <td class="px-2 py-1 border">0771234567</td>
                                <td class="px-2 py-1 border">Teacher</td>
                                <td class="px-2 py-1 border">2-I</td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>

            <div class="flex justify-between items-center">
                <h3 class="font-bold text-gray-800">Configured Sheets</h3>
                <button @click="showCreate = !showCreate" class="px-4 py-2 bg-[#2c5f2d] text-white rounded-xl text-sm font-bold hover:bg-[#1e4420]">
                    {{ showCreate ? 'Cancel' : '+ Add Sheet' }}
                </button>
            </div>

            <!-- Create Form -->
            <form v-if="showCreate" @submit.prevent="create" class="bg-white rounded-xl shadow-sm border p-6 space-y-4">
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Configuration Name</label>
                    <input v-model="form.name" type="text" class="w-full rounded-lg border-gray-300 text-sm" placeholder="e.g. Student Data 2026" required />
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Google Sheet URL or ID</label>
                    <input v-model="form.sheet_id" type="text" class="w-full rounded-lg border-gray-300 text-sm" placeholder="Paste full URL or just the Sheet ID" required @paste="(e) => { setTimeout(() => extractSheetId(form.sheet_id), 100); }" />
                    <p class="text-xs text-gray-400 mt-1">We'll auto-extract the Sheet ID from the URL</p>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Tab / Sheet Name (optional)</label>
                        <input v-model="form.sheet_name" type="text" class="w-full rounded-lg border-gray-300 text-sm" placeholder="e.g. Sheet1" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Data Type</label>
                        <select v-model="form.data_type" class="w-full rounded-lg border-gray-300 text-sm">
                            <option value="students">Students</option>
                            <option value="teachers">Teachers</option>
                            <option value="results">Exam Results</option>
                        </select>
                    </div>
                </div>
                <button type="submit" :disabled="form.processing" class="px-6 py-2 bg-[#2c5f2d] text-white rounded-lg text-sm font-bold hover:bg-[#1e4420]">Save Configuration</button>
            </form>

            <!-- Configs List -->
            <div class="space-y-3">
                <div v-for="config in configs" :key="config.id" class="bg-white rounded-xl shadow-sm border p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <h4 class="font-bold text-gray-900">{{ config.name }}</h4>
                            <p class="text-xs text-gray-500 mt-1">
                                Type: <span class="font-bold capitalize">{{ config.data_type }}</span> |
                                Sheet ID: <span class="font-mono text-xs">{{ config.sheet_id?.substring(0, 20) }}...</span>
                            </p>
                            <div class="flex items-center gap-3 mt-2">
                                <span class="px-2 py-0.5 rounded-full text-xs font-bold" :class="statusColors[config.sync_status]">{{ config.sync_status }}</span>
                                <span v-if="config.last_synced_at" class="text-xs text-gray-400">Last synced: {{ new Date(config.last_synced_at).toLocaleString() }}</span>
                            </div>
                            <p v-if="config.sync_log" class="text-xs mt-1" :class="config.sync_status === 'error' ? 'text-red-500' : 'text-green-600'">{{ config.sync_log }}</p>
                        </div>
                        <div class="flex gap-2">
                            <button @click="preview(config.id)" class="px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg text-xs font-bold hover:bg-gray-200">Preview</button>
                            <button @click="sync(config.id)" class="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-bold hover:bg-blue-700">Sync Now</button>
                            <button @click="destroy(config.id)" class="px-3 py-1.5 bg-red-50 text-red-600 rounded-lg text-xs font-bold hover:bg-red-100">Remove</button>
                        </div>
                    </div>
                </div>
                <p v-if="!configs?.length" class="text-center text-gray-400 italic py-8">No Google Sheets configured yet.</p>
            </div>

            <!-- Preview Modal -->
            <div v-if="previewData" class="bg-white rounded-xl shadow-sm border p-6">
                <div class="flex justify-between items-center mb-4">
                    <h4 class="font-bold text-gray-800">Sheet Preview ({{ previewData.total_rows || 0 }} rows)</h4>
                    <button @click="previewData = null" class="text-gray-400 hover:text-gray-600">Close</button>
                </div>
                <div v-if="previewData.error" class="text-red-500 text-sm">{{ previewData.error }}</div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full text-xs divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr><th v-for="h in previewData.headers" :key="h" class="px-3 py-2 text-left font-bold text-gray-500 uppercase">{{ h }}</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(row, i) in previewData.preview" :key="i" class="hover:bg-gray-50">
                                <td v-for="(cell, j) in row" :key="j" class="px-3 py-2 text-gray-700">{{ cell }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
