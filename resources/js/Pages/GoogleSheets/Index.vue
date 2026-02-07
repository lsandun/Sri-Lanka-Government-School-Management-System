<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ configs: Array, subjects: Array });
const showCreate = ref(false);
const showUpload = ref(false);
const previewData = ref(null);
const previewLoading = ref(false);

const form = useForm({
    name: '',
    sheet_id: '',
    sheet_name: '',
    data_type: 'students',
    column_mapping: null,
});

const uploadForm = useForm({
    file: null,
    data_type: 'students',
});

const create = () => {
    form.post(route('google-sheets.store'), {
        onSuccess: () => { showCreate.value = false; form.reset(); },
    });
};

const uploadFile = () => {
    uploadForm.post(route('google-sheets.upload'), {
        forceFormData: true,
        onSuccess: () => { showUpload.value = false; uploadForm.reset(); },
    });
};

const onFileChange = (e) => {
    uploadForm.file = e.target.files[0];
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

const copySubjects = () => {
    if (!props.subjects || !props.subjects.length) return;
    const text = props.subjects.join('\n');
    navigator.clipboard.writeText(text).then(() => {
        alert('Subjects copied to clipboard! You can now paste this list into your Google Form dropdown options.');
    });
};

const downloadSubjects = () => {
    if (!props.subjects || !props.subjects.length) return;
    const text = props.subjects.join('\n');
    const blob = new Blob([text], { type: 'text/plain' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'school_subjects_list.txt';
    a.click();
    window.URL.revokeObjectURL(url);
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

        <div class="max-w-5xl mx-auto py-6 space-y-6">

            <!-- Quick Actions Bar -->
            <div class="bg-white rounded-xl shadow-sm border p-5">
                <h3 class="font-bold text-gray-800 mb-4 text-sm uppercase tracking-wide">Quick Actions</h3>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                    <!-- Download Templates -->
                    <a :href="route('google-sheets.download-template', { type: 'students' })"
                       class="flex flex-col items-center p-4 bg-green-50 border border-green-200 rounded-xl hover:bg-green-100 transition-colors text-center group">
                        <svg class="w-8 h-8 text-green-600 mb-2 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span class="text-xs font-bold text-green-800">Student Template</span>
                        <span class="text-[10px] text-green-600 mt-0.5">Download CSV</span>
                    </a>
                    <a :href="route('google-sheets.download-template', { type: 'teachers' })"
                       class="flex flex-col items-center p-4 bg-blue-50 border border-blue-200 rounded-xl hover:bg-blue-100 transition-colors text-center group">
                        <svg class="w-8 h-8 text-blue-600 mb-2 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span class="text-xs font-bold text-blue-800">Teacher Template</span>
                        <span class="text-[10px] text-blue-600 mt-0.5">Download CSV</span>
                    </a>
                    <!-- Export Data -->
                    <a :href="route('google-sheets.export', { type: 'students' })"
                       class="flex flex-col items-center p-4 bg-purple-50 border border-purple-200 rounded-xl hover:bg-purple-100 transition-colors text-center group">
                        <svg class="w-8 h-8 text-purple-600 mb-2 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span class="text-xs font-bold text-purple-800">Export Students</span>
                        <span class="text-[10px] text-purple-600 mt-0.5">All data as CSV</span>
                    </a>
                    <a :href="route('google-sheets.export', { type: 'teachers' })"
                       class="flex flex-col items-center p-4 bg-amber-50 border border-amber-200 rounded-xl hover:bg-amber-100 transition-colors text-center group">
                        <svg class="w-8 h-8 text-amber-600 mb-2 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span class="text-xs font-bold text-amber-800">Export Teachers</span>
                        <span class="text-[10px] text-amber-600 mt-0.5">All data as CSV</span>
                    </a>
                </div>
            </div>

            <!-- CSV Upload Card -->
            <div class="bg-white rounded-xl shadow-sm border overflow-hidden">
                <button @click="showUpload = !showUpload" class="w-full p-4 flex items-center justify-between hover:bg-gray-50 transition-colors">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-indigo-100 rounded-xl flex items-center justify-center">
                            <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        </div>
                        <div class="text-left">
                            <h3 class="font-bold text-gray-800 text-sm">Upload CSV File</h3>
                            <p class="text-xs text-gray-500">Import students or teachers from a CSV file directly</p>
                        </div>
                    </div>
                    <svg class="w-5 h-5 text-gray-400 transition-transform" :class="{ 'rotate-180': showUpload }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <form v-if="showUpload" @submit.prevent="uploadFile" class="p-5 border-t space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase mb-1">CSV File</label>
                            <input type="file" @change="onFileChange" accept=".csv,.txt" class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-bold file:bg-[#2c5f2d] file:text-white hover:file:bg-[#1e4420]" required />
                            <p v-if="uploadForm.errors.file" class="text-red-500 text-xs mt-1">{{ uploadForm.errors.file }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Data Type</label>
                            <select v-model="uploadForm.data_type" class="w-full rounded-lg border-gray-300 text-sm">
                                <option value="students">Students</option>
                                <option value="teachers">Teachers</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="submit" :disabled="uploadForm.processing" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-bold hover:bg-indigo-700 disabled:opacity-50">
                            {{ uploadForm.processing ? 'Importing...' : 'Upload & Import' }}
                        </button>
                        <p class="text-xs text-gray-400">First row must be column headers. Use the template above for format.</p>
                    </div>
                </form>
            </div>

            <!-- Instructions -->
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-5">
                <h3 class="font-bold text-blue-800 mb-2">How to connect Google Sheets</h3>
                <ol class="text-sm text-blue-700 space-y-1 list-decimal ml-4">
                    <li>Create a new Google Sheet (use the templates above as format guide)</li>
                    <li>Click "Share" and set to <strong>"Anyone with the link can view"</strong></li>
                    <li>Copy the Sheet URL</li>
                    <li>Paste below and select data type</li>
                    <li>Click "Sync Now" to import data</li>
                </ol>
            </div>

            <!-- Subject List for Google Forms -->
            <div class="bg-purple-50 border border-purple-200 rounded-xl p-5" v-if="subjects && subjects.length > 0">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-3">
                    <div>
                        <h3 class="font-bold text-purple-800">Subject List (for Google Forms)</h3>
                        <p class="text-xs text-purple-600">Copy this list to your Google Form "Dropdown" options to prevent syntax errors.</p>
                    </div>
                    <div class="flex gap-2">
                        <button @click="copySubjects" class="px-3 py-1.5 bg-white border border-purple-200 text-purple-700 rounded-lg text-xs font-bold hover:bg-purple-50 flex items-center gap-1">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                            Copy List
                        </button>
                        <button @click="downloadSubjects" class="px-3 py-1.5 bg-white border border-purple-200 text-purple-700 rounded-lg text-xs font-bold hover:bg-purple-50 flex items-center gap-1">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            Download
                        </button>
                    </div>
                </div>
                <div class="bg-white rounded-lg border border-purple-200 p-2 max-h-40 overflow-y-auto">
                    <div class="flex flex-wrap gap-1">
                        <span v-for="subject in subjects" :key="subject" class="inline-block px-2 py-1 bg-purple-100 text-purple-700 text-xs rounded-md border border-purple-200">
                            {{ subject }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Template Guide -->
            <div class="bg-amber-50 border border-amber-200 rounded-xl p-5">
                <h3 class="font-bold text-amber-800 mb-3">Google Sheet Column Format (first row = headers)</h3>

                <div class="mb-3">
                    <h4 class="text-xs font-bold text-amber-700 uppercase mb-1">Students Sheet Headers:</h4>
                    <div class="bg-white rounded-lg border border-amber-200 p-2 overflow-x-auto">
                        <table class="text-xs">
                            <tr class="font-bold text-amber-800">
                                <td class="px-2 py-1 border">Index Number</td>
                                <td class="px-2 py-1 border">Full Name</td>
                                <td class="px-2 py-1 border">Gender</td>
                                <td class="px-2 py-1 border">Grade</td>
                                <td class="px-2 py-1 border">Class</td>
                                <td class="px-2 py-1 border">Guardian Name</td>
                                <td class="px-2 py-1 border">Contact</td>
                                <td class="px-2 py-1 border">Address</td>
                                <td class="px-2 py-1 border">Admission Date</td>
                            </tr>
                            <tr class="text-gray-500 italic">
                                <td class="px-2 py-1 border">STU-00001</td>
                                <td class="px-2 py-1 border">Kamal Perera</td>
                                <td class="px-2 py-1 border">Male</td>
                                <td class="px-2 py-1 border">6</td>
                                <td class="px-2 py-1 border">A</td>
                                <td class="px-2 py-1 border">Nimal Perera</td>
                                <td class="px-2 py-1 border">0771234567</td>
                                <td class="px-2 py-1 border">Ampara</td>
                                <td class="px-2 py-1 border">2020-01-15</td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div>
                    <h4 class="text-xs font-bold text-amber-700 uppercase mb-1">Teachers Sheet Headers:</h4>
                    <div class="bg-white rounded-lg border border-amber-200 p-2 overflow-x-auto">
                        <table class="text-xs">
                            <tr class="font-bold text-amber-800">
                                <td class="px-2 py-1 border">Emp Number</td>
                                <td class="px-2 py-1 border">Full Name</td>
                                <td class="px-2 py-1 border">NIC</td>
                                <td class="px-2 py-1 border">Gender</td>
                                <td class="px-2 py-1 border">Phone</td>
                                <td class="px-2 py-1 border">Designation</td>
                                <td class="px-2 py-1 border">Service Grade</td>
                                <td class="px-2 py-1 border">EPF No</td>
                                <td class="px-2 py-1 border">Teacher Reg No</td>
                                <td class="px-2 py-1 border">Salary Increment Date</td>
                                <td class="px-2 py-1 border">Subjects</td>
                            </tr>
                            <tr class="text-gray-500 italic">
                                <td class="px-2 py-1 border">E12345</td>
                                <td class="px-2 py-1 border">Mr. A. Perera</td>
                                <td class="px-2 py-1 border">901234567V</td>
                                <td class="px-2 py-1 border">Male</td>
                                <td class="px-2 py-1 border">0771234567</td>
                                <td class="px-2 py-1 border">Teacher</td>
                                <td class="px-2 py-1 border">Class 2-I</td>
                                <td class="px-2 py-1 border">EPF001</td>
                                <td class="px-2 py-1 border">REG001</td>
                                <td class="px-2 py-1 border">2025-01-01</td>
                                <td class="px-2 py-1 border">Mathematics, Science</td>
                            </tr>
                        </table>
                    </div>
                    <p class="text-xs text-green-600 mt-1">
                        <strong>Emp Number</strong> = Official Government Employee Number (අනු අංකය)
                    </p>
                </div>
            </div>

            <div class="flex justify-between items-center">
                <h3 class="font-bold text-gray-800">Linked Google Sheets</h3>
                <button @click="showCreate = !showCreate" class="px-4 py-2 bg-[#2c5f2d] text-white rounded-xl text-sm font-bold hover:bg-[#1e4420]">
                    {{ showCreate ? 'Cancel' : '+ Link Google Sheet' }}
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
                <p v-if="!configs?.length" class="text-center text-gray-400 italic py-8">No Google Sheets linked yet. Click "+ Link Google Sheet" above to get started.</p>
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
