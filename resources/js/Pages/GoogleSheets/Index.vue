<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({ configs: Array, subjects: Array, studentCount: Number, teacherCount: Number });
const showCreate = ref(false);
const showUpload = ref(false);
const previewData = ref(null);
const previewLoading = ref(false);
const activeTab = ref('import'); // 'import' | 'forms-guide'
const showFormsGuide = ref('student'); // 'student' | 'teacher'
const syncingId = ref(null);
const showMergeInfo = ref(false);

const page = usePage();
const flash = computed(() => page.props.flash || {});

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
    syncingId.value = id;
    router.post(route('google-sheets.sync', id), {}, {
        onFinish: () => { syncingId.value = null; },
    });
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
    syncing: 'bg-blue-100 text-blue-600 animate-pulse',
    success: 'bg-green-100 text-green-700',
    error: 'bg-red-100 text-red-600',
};

const statusIcons = {
    pending: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
    syncing: 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15',
    success: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
    error: 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
};

// Google Form field definitions for student form
const studentFormFields = [
    { name: 'Index Number', sinhala: 'ඇතුළත් අංකය', type: 'Short answer', required: true, description: 'Student unique ID (e.g. STU-00001)', sinhalaDesc: 'සිසුවාගේ අනන්‍ය හැඳුනුම්පත් අංකය (උදා: STU-00001)' },
    { name: 'Full Name', sinhala: 'සම්පූර්ණ නම', type: 'Short answer', required: true, description: 'Full name of the student', sinhalaDesc: 'සිසුවාගේ සම්පූර්ණ නම සිංහලෙන් හෝ ඉංග්‍රීසියෙන් ලියන්න' },
    { name: 'Gender', sinhala: 'ස්ත්‍රී / පුරුෂ භාවය', type: 'Dropdown', required: true, options: ['Male', 'Female'], description: 'Select gender', sinhalaDesc: 'සිසුවාගේ ස්ත්‍රී / පුරුෂ භාවය තෝරන්න' },
    { name: 'Grade', sinhala: 'ශ්‍රේණිය', type: 'Dropdown', required: true, options: ['1','2','3','4','5','6','7','8','9','10','11','12','13'], description: 'Select the grade (1-13)', sinhalaDesc: 'සිසුවා ඉගෙනුම ලබන ශ්‍රේණිය තෝරන්න (1-13)' },
    { name: 'Class', sinhala: 'පන්තිය', type: 'Dropdown', required: true, options: ['A','B','C','D','E'], description: 'Select the class section', sinhalaDesc: 'සිසුවා ඉගෙනුම ලබන පන්ති අංශය තෝරන්න' },
    { name: 'Guardian Name', sinhala: 'භාරකරුගේ නම', type: 'Short answer', required: true, description: 'Parent or guardian full name', sinhalaDesc: 'දෙමව්පියන්ගේ හෝ භාරකරුවාගේ සම්පූර්ණ නම' },
    { name: 'Contact Number', sinhala: 'දුරකථන අංකය', type: 'Short answer', required: true, description: 'Phone number (e.g. 0771234567)', sinhalaDesc: 'භාරකරුගේ දුරකථන අංකය (උදා: 0771234567)' },
    { name: 'Address', sinhala: 'ලිපිනය', type: 'Paragraph', required: false, description: 'Home address', sinhalaDesc: 'සිසුවාගේ නිවසේ ලිපිනය' },
    { name: 'Date of Birth', sinhala: 'උපන් දිනය', type: 'Date', required: false, description: 'Date of birth', sinhalaDesc: 'සිසුවාගේ උපන් දිනය (YYYY-MM-DD)' },
    { name: 'Admission Date', sinhala: 'ඇතුළත් වූ දිනය', type: 'Date', required: false, description: 'Date of school admission', sinhalaDesc: 'පාසලට ඇතුළත් වූ දිනය' },
    { name: 'Parent Email', sinhala: 'දෙමව්පියන්ගේ ඊමේල්', type: 'Short answer', required: false, description: 'Email address (optional)', sinhalaDesc: 'භාරකරුගේ ඊමේල් ලිපිනය (අවශ්‍ය නම්)' },
];

// Google Form field definitions for teacher form
const teacherFormFields = [
    { name: 'Emp Number', sinhala: 'අනු අංකය (Emp Number)', type: 'Short answer', required: true, description: 'Official Government Employee Number', sinhalaDesc: 'රජයේ නිලධාරී අනු අංකය (උදා: E12345)' },
    { name: 'Title', sinhala: 'මාතෘකාව', type: 'Dropdown', required: true, options: ['Mr', 'Mrs', 'Ms', 'Dr', 'Rev'], description: 'Select title/salutation', sinhalaDesc: 'ගුරුතුමා/ගුරුතුමිය ගේ මාතෘකාව තෝරන්න' },
    { name: 'Full Name', sinhala: 'සම්පූර්ණ නම', type: 'Short answer', required: true, description: 'Full name of the teacher', sinhalaDesc: 'ගුරුතුමා/ගුරුතුමිය ගේ සම්පූර්ණ නම' },
    { name: 'NIC', sinhala: 'ජාතික හැඳුනුම්පත් අංකය', type: 'Short answer', required: true, description: 'National Identity Card number', sinhalaDesc: 'ජාතික හැඳුනුම්පත් අංකය (උදා: 901234567V හෝ 199012345678)' },
    { name: 'Gender', sinhala: 'ස්ත්‍රී / පුරුෂ භාවය', type: 'Dropdown', required: true, options: ['Male', 'Female'], description: 'Select gender', sinhalaDesc: 'ස්ත්‍රී / පුරුෂ භාවය තෝරන්න' },
    { name: 'Phone', sinhala: 'දුරකථන අංකය', type: 'Short answer', required: true, description: 'Mobile number', sinhalaDesc: 'දුරකථන අංකය (උදා: 0771234567)' },
    { name: 'Designation', sinhala: 'තනතුර', type: 'Dropdown', required: true, options: ['Teacher', 'Principal', 'Vice Principal', 'Sectional Head', 'Lab Technician'], description: 'Current designation', sinhalaDesc: 'දැනට දරන තනතුර තෝරන්න' },
    { name: 'Service Grade', sinhala: 'සේවා ශ්‍රේණිය', type: 'Dropdown', required: true, options: ['Class 2-I', 'Class 2-II', 'Class 3-I', 'Class 3-II', 'Class 3-III', 'Unclassified'], description: 'Current service grade/class', sinhalaDesc: 'දැනට සිටින සේවා ශ්‍රේණිය තෝරන්න' },
    { name: 'EPF No', sinhala: 'අර්ථ සාධක අරමුදල් අංකය', type: 'Short answer', required: false, description: 'Employees Provident Fund number', sinhalaDesc: 'අර්ථ සාධක අරමුදල් (EPF) අංකය' },
    { name: 'Teacher Reg No', sinhala: 'ගුරු ලියාපදිංචි අංකය', type: 'Short answer', required: false, description: 'Teacher Registration Number', sinhalaDesc: 'ගුරු ලියාපදිංචි අංකය (ගුරු ලියාපදිංචි අංකය)' },
    { name: 'Salary Increment Date', sinhala: 'වැටුප් වර්ධක දිනය', type: 'Date', required: false, description: 'Next salary increment date', sinhalaDesc: 'ඊළඟ වැටුප් වර්ධක දිනය' },
    { name: 'Subjects', sinhala: 'උගන්වන විෂයයන්', type: 'Checkbox (Multiple)', required: true, options: 'FROM_SYSTEM', description: 'Subjects taught (use system subject list)', sinhalaDesc: 'උගන්වන විෂයයන් තෝරන්න (එකකට වඩා තෝරා ගත හැක)' },
    { name: 'Date of Birth', sinhala: 'උපන් දිනය', type: 'Date', required: false, description: 'Date of birth', sinhalaDesc: 'උපන් දිනය' },
    { name: 'Address', sinhala: 'ලිපිනය', type: 'Paragraph', required: false, description: 'Residential address', sinhalaDesc: 'පදිංචි ලිපිනය' },
    { name: 'Email', sinhala: 'ඊමේල්', type: 'Short answer', required: false, description: 'Email address', sinhalaDesc: 'ඊමේල් ලිපිනය' },
    { name: 'Appointment Date', sinhala: 'පත්වීම් දිනය', type: 'Date', required: false, description: 'Date of first government appointment', sinhalaDesc: 'ප්‍රථම රජයේ පත්වීම ලැබූ දිනය' },
    { name: 'Date Joined School', sinhala: 'පාසලට පැමිණි දිනය', type: 'Date', required: false, description: 'Date joined this school', sinhalaDesc: 'මෙම පාසලට වාර්තා කළ දිනය' },
];

const typeColor = (type) => {
    const colors = {
        'Short answer': 'bg-blue-100 text-blue-700',
        'Paragraph': 'bg-indigo-100 text-indigo-700',
        'Dropdown': 'bg-amber-100 text-amber-700',
        'Date': 'bg-green-100 text-green-700',
        'Checkbox (Multiple)': 'bg-purple-100 text-purple-700',
    };
    return colors[type] || 'bg-gray-100 text-gray-600';
};
</script>

<template>
    <Head title="Google Sheets & Data Import" />
    <AuthenticatedLayout>
        <template #header>Google Sheets & Data Import</template>

        <div class="max-w-5xl mx-auto py-6 space-y-6">

            <!-- Flash Messages -->
            <div v-if="$page.props.flash?.success" class="bg-green-50 border border-green-300 rounded-xl p-4 flex items-start gap-3">
                <svg class="w-5 h-5 text-green-600 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p class="text-sm font-bold text-green-800">Import Successful</p>
                    <p class="text-sm text-green-700 mt-0.5">{{ $page.props.flash.success }}</p>
                </div>
            </div>

            <!-- Database Stats Banner -->
            <div class="bg-white rounded-xl shadow-sm border p-5">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide">Current Database</h3>
                    <button @click="showMergeInfo = !showMergeInfo" class="text-xs text-blue-600 hover:text-blue-800 underline">
                        How does data merge work?
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div class="bg-green-50 border border-green-200 rounded-xl p-4 text-center">
                        <p class="text-3xl font-black text-green-700">{{ studentCount || 0 }}</p>
                        <p class="text-xs font-bold text-green-600 mt-1">Students in Database</p>
                    </div>
                    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-center">
                        <p class="text-3xl font-black text-blue-700">{{ teacherCount || 0 }}</p>
                        <p class="text-xs font-bold text-blue-600 mt-1">Teachers in Database</p>
                    </div>
                </div>

                <!-- Merge Info Popup -->
                <div v-if="showMergeInfo" class="mt-4 bg-blue-50 border border-blue-200 rounded-xl p-4">
                    <h4 class="font-bold text-blue-800 text-sm mb-2">Data Merge Behavior</h4>
                    <ul class="text-xs text-blue-700 space-y-1.5">
                        <li class="flex items-start gap-2">
                            <span class="w-5 h-5 rounded-full bg-green-200 text-green-800 flex items-center justify-center text-[10px] font-black flex-shrink-0 mt-0.5">+</span>
                            <span><strong>New records</strong> are added to the database when the identifier (Index Number / Emp Number) does not exist.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="w-5 h-5 rounded-full bg-amber-200 text-amber-800 flex items-center justify-center text-[10px] font-black flex-shrink-0 mt-0.5">~</span>
                            <span><strong>Existing records</strong> are updated (merged) - only non-empty fields from the sheet overwrite existing data. Empty cells will NOT erase your data.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="w-5 h-5 rounded-full bg-gray-200 text-gray-800 flex items-center justify-center text-[10px] font-black flex-shrink-0 mt-0.5">-</span>
                            <span><strong>Deleted records</strong> will be restored if re-imported. No data is ever permanently lost.</span>
                        </li>
                    </ul>
                    <p class="text-xs text-blue-600 mt-2 italic">Your existing data is always safe. New data merges with the existing database.</p>
                </div>
            </div>

            <!-- Tab Navigation -->
            <div class="flex bg-white rounded-xl shadow-sm border overflow-hidden">
                <button @click="activeTab = 'import'" class="flex-1 px-6 py-3 text-sm font-bold transition-colors"
                    :class="activeTab === 'import' ? 'bg-[#2c5f2d] text-white' : 'text-gray-600 hover:bg-gray-50'">
                    <span class="flex items-center justify-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        Import Data
                    </span>
                </button>
                <button @click="activeTab = 'forms-guide'" class="flex-1 px-6 py-3 text-sm font-bold transition-colors"
                    :class="activeTab === 'forms-guide' ? 'bg-[#2c5f2d] text-white' : 'text-gray-600 hover:bg-gray-50'">
                    <span class="flex items-center justify-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        Google Forms Guide
                    </span>
                </button>
            </div>

            <!-- ==================== IMPORT TAB ==================== -->
            <template v-if="activeTab === 'import'">

                <!-- Quick Actions Bar -->
                <div class="bg-white rounded-xl shadow-sm border p-5">
                    <h3 class="font-bold text-gray-800 mb-4 text-sm uppercase tracking-wide">Quick Actions</h3>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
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
                        <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 mb-2">
                            <p class="text-xs text-amber-700">
                                <strong>Merge mode:</strong> Existing records will be updated with new data. New records will be added. Your existing data is safe.
                            </p>
                        </div>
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
                            <button type="submit" :disabled="uploadForm.processing" class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-bold hover:bg-indigo-700 disabled:opacity-50 flex items-center gap-2">
                                <svg v-if="uploadForm.processing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                {{ uploadForm.processing ? 'Importing & Merging...' : 'Upload & Merge' }}
                            </button>
                            <p class="text-xs text-gray-400">First row must be column headers. Use the template above for format.</p>
                        </div>
                    </form>
                </div>

                <!-- How to Connect Instructions -->
                <div class="bg-blue-50 border border-blue-200 rounded-xl p-5">
                    <h3 class="font-bold text-blue-800 mb-2">How to connect Google Sheets</h3>
                    <ol class="text-sm text-blue-700 space-y-1 list-decimal ml-4">
                        <li>Create a new Google Sheet (use the templates above as format guide)</li>
                        <li>Click "Share" and set to <strong>"Anyone with the link can view"</strong></li>
                        <li>Copy the Sheet URL</li>
                        <li>Paste below and select data type</li>
                        <li>Click "Sync Now" to import & merge data</li>
                    </ol>
                    <p class="text-xs text-blue-600 mt-2 italic">Data from Google Sheets is merged into your existing database. Existing records are updated, new ones are added.</p>
                </div>

                <!-- Subject List for Google Forms -->
                <div class="bg-purple-50 border border-purple-200 rounded-xl p-5" v-if="subjects && subjects.length > 0">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-3">
                        <div>
                            <h3 class="font-bold text-purple-800">Subject List (for Google Forms)</h3>
                            <p class="text-xs text-purple-600">Copy this list to your Google Form "Dropdown" or "Checkbox" options to prevent syntax errors.</p>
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
                            <table class="text-xs w-full whitespace-nowrap">
                                <tr class="font-bold text-amber-800 bg-amber-50">
                                    <td class="px-2 py-1 border">Index Number</td>
                                    <td class="px-2 py-1 border">Full Name</td>
                                    <td class="px-2 py-1 border">Gender</td>
                                    <td class="px-2 py-1 border">Grade</td>
                                    <td class="px-2 py-1 border">Class</td>
                                    <td class="px-2 py-1 border">Guardian Name</td>
                                    <td class="px-2 py-1 border">Contact Number</td>
                                    <td class="px-2 py-1 border">Address</td>
                                    <td class="px-2 py-1 border">Date of Birth</td>
                                    <td class="px-2 py-1 border">Admission Date</td>
                                    <td class="px-2 py-1 border">Parent Email</td>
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
                                    <td class="px-2 py-1 border">2010-05-15</td>
                                    <td class="px-2 py-1 border">2020-01-15</td>
                                    <td class="px-2 py-1 border">nimal@example.com</td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <div>
                        <h4 class="text-xs font-bold text-amber-700 uppercase mb-1">Teachers Sheet Headers:</h4>
                        <div class="bg-white rounded-lg border border-amber-200 p-2 overflow-x-auto">
                            <table class="text-xs w-full whitespace-nowrap">
                                <tr class="font-bold text-amber-800 bg-amber-50">
                                    <td class="px-2 py-1 border">Emp Number</td>
                                    <td class="px-2 py-1 border">Title</td>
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
                                    <td class="px-2 py-1 border">Date of Birth</td>
                                    <td class="px-2 py-1 border">Address</td>
                                    <td class="px-2 py-1 border">Email</td>
                                    <td class="px-2 py-1 border">Appointment Date</td>
                                    <td class="px-2 py-1 border">Date Joined School</td>
                                </tr>
                                <tr class="text-gray-500 italic">
                                    <td class="px-2 py-1 border">E12345</td>
                                    <td class="px-2 py-1 border">Mr</td>
                                    <td class="px-2 py-1 border">A. Perera</td>
                                    <td class="px-2 py-1 border">851234567V</td>
                                    <td class="px-2 py-1 border">Male</td>
                                    <td class="px-2 py-1 border">0771234567</td>
                                    <td class="px-2 py-1 border">Teacher</td>
                                    <td class="px-2 py-1 border">Class 2-I</td>
                                    <td class="px-2 py-1 border">EPF001</td>
                                    <td class="px-2 py-1 border">REG001</td>
                                    <td class="px-2 py-1 border">2025-01-01</td>
                                    <td class="px-2 py-1 border">Maths, Science</td>
                                    <td class="px-2 py-1 border">1985-05-10</td>
                                    <td class="px-2 py-1 border">Col 07</td>
                                    <td class="px-2 py-1 border">a@b.com</td>
                                    <td class="px-2 py-1 border">2010-01-01</td>
                                    <td class="px-2 py-1 border">2015-01-01</td>
                                </tr>
                            </table>
                        </div>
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
                    <div class="bg-green-50 border border-green-200 rounded-lg p-3 mb-2">
                        <p class="text-xs text-green-700">
                            <strong>Tip:</strong> You can paste the full Google Sheet URL below - the Sheet ID will be extracted automatically.
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Configuration Name</label>
                        <input v-model="form.name" type="text" class="w-full rounded-lg border-gray-300 text-sm" placeholder="e.g. Student Data 2026" required />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Google Sheet URL or ID</label>
                        <input v-model="form.sheet_id" type="text" class="w-full rounded-lg border-gray-300 text-sm" placeholder="Paste full URL or just the Sheet ID" required @paste="(e) => { setTimeout(() => extractSheetId(form.sheet_id), 100); }" @input="extractSheetId(form.sheet_id)" />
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
                        <div class="flex items-start justify-between">
                            <div class="flex-1">
                                <h4 class="font-bold text-gray-900">{{ config.name }}</h4>
                                <p class="text-xs text-gray-500 mt-1">
                                    Type: <span class="font-bold capitalize">{{ config.data_type }}</span> |
                                    Sheet ID: <span class="font-mono text-xs">{{ config.sheet_id?.substring(0, 20) }}...</span>
                                </p>
                                <div class="flex items-center gap-3 mt-2">
                                    <span class="px-2 py-0.5 rounded-full text-xs font-bold flex items-center gap-1" :class="statusColors[config.sync_status]">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="statusIcons[config.sync_status]"/></svg>
                                        {{ config.sync_status }}
                                    </span>
                                    <span v-if="config.last_synced_at" class="text-xs text-gray-400">Last synced: {{ new Date(config.last_synced_at).toLocaleString() }}</span>
                                </div>
                                <!-- Sync Log with detailed merge stats -->
                                <div v-if="config.sync_log" class="mt-2 text-xs rounded-lg p-2"
                                    :class="config.sync_status === 'error' ? 'bg-red-50 text-red-600 border border-red-200' : 'bg-green-50 text-green-700 border border-green-200'">
                                    <div v-if="config.sync_status !== 'error'" class="flex items-center gap-1">
                                        <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        <span>{{ config.sync_log }}</span>
                                    </div>
                                    <div v-else class="flex items-center gap-1">
                                        <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        <span>{{ config.sync_log }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex gap-2 ml-4">
                                <button @click="preview(config.id)" :disabled="previewLoading" class="px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg text-xs font-bold hover:bg-gray-200">Preview</button>
                                <button @click="sync(config.id)" :disabled="syncingId === config.id" class="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-bold hover:bg-blue-700 disabled:opacity-50 flex items-center gap-1">
                                    <svg v-if="syncingId === config.id" class="animate-spin w-3 h-3" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                    {{ syncingId === config.id ? 'Syncing...' : 'Sync Now' }}
                                </button>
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
                        <button @click="previewData = null" class="text-gray-400 hover:text-gray-600 flex items-center gap-1 text-xs">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            Close
                        </button>
                    </div>
                    <div v-if="previewData.error" class="text-red-500 text-sm bg-red-50 p-3 rounded-lg">{{ previewData.error }}</div>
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
            </template>

            <!-- ==================== GOOGLE FORMS GUIDE TAB ==================== -->
            <template v-if="activeTab === 'forms-guide'">

                <!-- Intro -->
                <div class="bg-gradient-to-br from-green-50 to-emerald-50 border border-green-200 rounded-xl p-6">
                    <h3 class="font-bold text-green-800 text-lg mb-2">Google Forms Setup Guide</h3>
                    <p class="text-sm text-green-700 mb-3">
                        This guide shows you exactly how to create Google Forms for collecting student and teacher data.
                        Each field shows the correct <strong>question type</strong> (Dropdown, Short answer, Date, etc.) and includes
                        <strong>Sinhala descriptions</strong> you can add below each question so that anyone can understand the form.
                    </p>
                    <div class="bg-white rounded-lg border border-green-200 p-3">
                        <h4 class="text-xs font-bold text-green-700 uppercase mb-2">Steps to create the form:</h4>
                        <ol class="text-xs text-green-700 space-y-1 list-decimal ml-4">
                            <li>Go to <strong>Google Forms</strong> (forms.google.com)</li>
                            <li>Click <strong>"Blank form"</strong> to create a new form</li>
                            <li>Add each question below using the correct <strong>question type</strong></li>
                            <li>Copy the <strong>Sinhala description</strong> into the "Description" field under each question</li>
                            <li>For <strong>Dropdown/Checkbox</strong> fields, add the options listed below</li>
                            <li>Once done, link the form's <strong>Response Sheet</strong> to this system</li>
                        </ol>
                    </div>
                </div>

                <!-- Form Type Selector -->
                <div class="flex bg-white rounded-xl shadow-sm border overflow-hidden">
                    <button @click="showFormsGuide = 'student'" class="flex-1 px-6 py-3 text-sm font-bold transition-colors"
                        :class="showFormsGuide === 'student' ? 'bg-green-600 text-white' : 'text-gray-600 hover:bg-gray-50'">
                        Student Form
                    </button>
                    <button @click="showFormsGuide = 'teacher'" class="flex-1 px-6 py-3 text-sm font-bold transition-colors"
                        :class="showFormsGuide === 'teacher' ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-50'">
                        Teacher Form
                    </button>
                </div>

                <!-- Student Form Guide -->
                <div v-if="showFormsGuide === 'student'" class="space-y-3">
                    <div class="bg-green-50 border border-green-200 rounded-xl p-4">
                        <h3 class="font-bold text-green-800 mb-1">Student Registration Form</h3>
                        <p class="text-xs text-green-600">සිසුන් ලියාපදිංචි කිරීමේ පෝරමය - Student Registration Form</p>
                    </div>

                    <div v-for="(field, idx) in studentFormFields" :key="field.name"
                        class="bg-white rounded-xl shadow-sm border overflow-hidden">
                        <div class="p-4">
                            <div class="flex items-start justify-between mb-2">
                                <div class="flex items-center gap-2">
                                    <span class="w-6 h-6 rounded-full bg-green-100 text-green-700 flex items-center justify-center text-xs font-bold">{{ idx + 1 }}</span>
                                    <div>
                                        <h4 class="font-bold text-gray-800 text-sm">{{ field.name }}</h4>
                                        <p class="text-xs text-gray-500">{{ field.sinhala }}</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold" :class="typeColor(field.type)">{{ field.type }}</span>
                                    <span v-if="field.required" class="px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-600">Required</span>
                                    <span v-else class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-500">Optional</span>
                                </div>
                            </div>

                            <!-- Sinhala Description to copy -->
                            <div class="bg-gray-50 rounded-lg p-3 mt-2 border">
                                <p class="text-[10px] font-bold text-gray-400 uppercase mb-1">Description (copy this to Google Form):</p>
                                <p class="text-xs text-gray-700">{{ field.sinhalaDesc }}</p>
                            </div>

                            <!-- Options for Dropdown/Checkbox -->
                            <div v-if="field.options && field.options !== 'FROM_SYSTEM'" class="mt-2 bg-amber-50 rounded-lg p-3 border border-amber-200">
                                <p class="text-[10px] font-bold text-amber-600 uppercase mb-1">Dropdown Options:</p>
                                <div class="flex flex-wrap gap-1">
                                    <span v-for="opt in field.options" :key="opt" class="px-2 py-0.5 bg-white border border-amber-200 rounded text-xs text-amber-700">{{ opt }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Teacher Form Guide -->
                <div v-if="showFormsGuide === 'teacher'" class="space-y-3">
                    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
                        <h3 class="font-bold text-blue-800 mb-1">Teacher Registration Form</h3>
                        <p class="text-xs text-blue-600">ගුරුවරුන් ලියාපදිංචි කිරීමේ පෝරමය - Teacher Registration Form</p>
                    </div>

                    <div v-for="(field, idx) in teacherFormFields" :key="field.name"
                        class="bg-white rounded-xl shadow-sm border overflow-hidden">
                        <div class="p-4">
                            <div class="flex items-start justify-between mb-2">
                                <div class="flex items-center gap-2">
                                    <span class="w-6 h-6 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center text-xs font-bold">{{ idx + 1 }}</span>
                                    <div>
                                        <h4 class="font-bold text-gray-800 text-sm">{{ field.name }}</h4>
                                        <p class="text-xs text-gray-500">{{ field.sinhala }}</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold" :class="typeColor(field.type)">{{ field.type }}</span>
                                    <span v-if="field.required" class="px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-600">Required</span>
                                    <span v-else class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-500">Optional</span>
                                </div>
                            </div>

                            <!-- Sinhala Description to copy -->
                            <div class="bg-gray-50 rounded-lg p-3 mt-2 border">
                                <p class="text-[10px] font-bold text-gray-400 uppercase mb-1">Description (copy this to Google Form):</p>
                                <p class="text-xs text-gray-700">{{ field.sinhalaDesc }}</p>
                            </div>

                            <!-- Options for Dropdown/Checkbox -->
                            <div v-if="field.options && field.options !== 'FROM_SYSTEM'" class="mt-2 bg-amber-50 rounded-lg p-3 border border-amber-200">
                                <p class="text-[10px] font-bold text-amber-600 uppercase mb-1">{{ field.type === 'Checkbox (Multiple)' ? 'Checkbox' : 'Dropdown' }} Options:</p>
                                <div class="flex flex-wrap gap-1">
                                    <span v-for="opt in field.options" :key="opt" class="px-2 py-0.5 bg-white border border-amber-200 rounded text-xs text-amber-700">{{ opt }}</span>
                                </div>
                            </div>

                            <!-- Subjects from system -->
                            <div v-if="field.options === 'FROM_SYSTEM' && subjects && subjects.length > 0" class="mt-2 bg-purple-50 rounded-lg p-3 border border-purple-200">
                                <div class="flex items-center justify-between mb-2">
                                    <p class="text-[10px] font-bold text-purple-600 uppercase">Checkbox Options (from system subjects):</p>
                                    <button @click="copySubjects" class="text-[10px] text-purple-600 underline hover:text-purple-800">Copy All</button>
                                </div>
                                <div class="flex flex-wrap gap-1 max-h-24 overflow-y-auto">
                                    <span v-for="subject in subjects" :key="subject" class="px-2 py-0.5 bg-white border border-purple-200 rounded text-xs text-purple-700">{{ subject }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- How to link responses -->
                <div class="bg-gradient-to-br from-indigo-50 to-purple-50 border border-indigo-200 rounded-xl p-5">
                    <h3 class="font-bold text-indigo-800 mb-2">After Creating the Form</h3>
                    <ol class="text-sm text-indigo-700 space-y-2 list-decimal ml-4">
                        <li>Go to the <strong>Responses</strong> tab in your Google Form</li>
                        <li>Click the <strong>Google Sheets icon</strong> to create a linked response spreadsheet</li>
                        <li>Open the spreadsheet and click <strong>"Share" > "Anyone with the link can view"</strong></li>
                        <li>Come back to the <strong>Import Data</strong> tab in this system</li>
                        <li>Click <strong>"+ Link Google Sheet"</strong> and paste the spreadsheet URL</li>
                        <li>Click <strong>"Sync Now"</strong> whenever new responses come in - data will be <strong>merged</strong> automatically</li>
                    </ol>
                </div>

            </template>

        </div>
    </AuthenticatedLayout>
</template>
