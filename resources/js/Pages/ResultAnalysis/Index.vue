<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
    olSubjectCodes: { type: Object, default: () => ({}) },
    alSubjectCodes: { type: Object, default: () => ({}) },
});

// ─── State ─────────────────────────────────────────────────────
const step = ref('upload'); // upload | map | results
const examType = ref('ol');
const loading = ref(false);
const error = ref('');

// Uploaded file data
const headers = ref([]);
const preview = ref([]);
const totalRows = ref(0);
const detectedFormat = ref('plain');

// Column mapping
const indexColumn = ref('');
const nameColumn = ref('');
const subjectColumns = ref([]);

// Analysis results
const analysisResults = ref(null);

// ─── Helpers ────────────────────────────────────────────────────
const gradeColors = {
    'A': 'bg-green-100 text-green-700',
    'B': 'bg-blue-100 text-blue-700',
    'C': 'bg-yellow-100 text-yellow-700',
    'S': 'bg-orange-100 text-orange-700',
    'W': 'bg-red-100 text-red-700',
    'F': 'bg-red-100 text-red-700',
    'AB': 'bg-gray-100 text-gray-500',
};

const availableSubjectHeaders = computed(() => {
    return headers.value.filter(h => h !== indexColumn.value && h !== nameColumn.value);
});

// Get the actual subject names used in results (may be resolved from codes)
const resolvedSubjectNames = computed(() => {
    if (!analysisResults.value) return [];
    const names = new Set();
    for (const student of analysisResults.value.students) {
        for (const name of Object.keys(student.subjects)) {
            names.add(name);
        }
    }
    return Array.from(names);
});

// ─── Step 1: Upload ────────────────────────────────────────────
const selectFile = async (e) => {
    const file = e.target.files[0];
    if (!file) return;

    loading.value = true;
    error.value = '';

    const formData = new FormData();
    formData.append('file', file);
    formData.append('exam_type', examType.value);

    try {
        const response = await fetch(route('result-analysis.upload'), {
            method: 'POST',
            body: formData,
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        });

        const data = await response.json();

        if (response.ok) {
            headers.value = data.headers;
            preview.value = data.preview;
            totalRows.value = data.total_rows;
            detectedFormat.value = data.detected_format || 'plain';

            // Auto-detect index column
            indexColumn.value = '';
            nameColumn.value = '';
            for (const h of headers.value) {
                const lower = h.toLowerCase();
                if (!indexColumn.value && (lower.includes('index') || lower.includes('admission') || lower.includes('reg') || lower === 'no' || lower === 'no.')) {
                    indexColumn.value = h;
                }
                if (!nameColumn.value && (lower.includes('name'))) {
                    nameColumn.value = h;
                }
            }

            // Auto-select remaining as subjects
            subjectColumns.value = headers.value.filter(h => h !== indexColumn.value && h !== nameColumn.value);
            step.value = 'map';
        } else {
            error.value = data.error || 'Upload failed';
        }
    } catch (e2) {
        error.value = 'Network error. Please try again.';
    }

    loading.value = false;
};

// ─── Step 2: Column Mapping ────────────────────────────────────
const toggleSubject = (h) => {
    const idx = subjectColumns.value.indexOf(h);
    if (idx > -1) subjectColumns.value.splice(idx, 1);
    else subjectColumns.value.push(h);
};

const isSubject = (h) => subjectColumns.value.includes(h);

// ─── Step 3: Analyze ───────────────────────────────────────────
const analyze = async () => {
    if (!indexColumn.value || subjectColumns.value.length === 0) return;

    loading.value = true;
    error.value = '';

    try {
        const response = await fetch(route('result-analysis.analyze'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({
                column_mapping: {
                    index_number: indexColumn.value,
                    name: nameColumn.value,
                    subjects: subjectColumns.value,
                },
                exam_type: examType.value,
            }),
        });

        const data = await response.json();

        if (response.ok) {
            analysisResults.value = data;
            step.value = 'results';
        } else {
            error.value = data.error || 'Analysis failed';
        }
    } catch (e2) {
        error.value = 'Analysis failed. Please try again.';
    }

    loading.value = false;
};

// ─── Reset ─────────────────────────────────────────────────────
const resetAll = () => {
    step.value = 'upload';
    headers.value = [];
    preview.value = [];
    totalRows.value = 0;
    detectedFormat.value = 'plain';
    indexColumn.value = '';
    nameColumn.value = '';
    subjectColumns.value = [];
    analysisResults.value = null;
    error.value = '';
};

// ─── Computed for results display ──────────────────────────────
const isOL = computed(() => analysisResults.value?.type === 'ol');
const isAL = computed(() => analysisResults.value?.type === 'al');
const activeTab = ref('overview'); // overview | students | subjects | zonal
</script>

<template>
    <Head title="Result Sheet Analysis" />
    <AuthenticatedLayout>
        <template #header>Result Sheet Analysis</template>

        <div class="max-w-7xl mx-auto py-6 space-y-6">

            <!-- Step Indicator -->
            <div class="flex items-center justify-center gap-2">
                <div v-for="(s, i) in ['Upload', 'Map Columns', 'Results']" :key="s" class="flex items-center">
                    <div class="flex items-center justify-center w-8 h-8 rounded-full text-xs font-bold transition-all"
                        :class="{
                            'bg-[#2c5f2d] text-white': (step === 'upload' && i === 0) || (step === 'map' && i <= 1) || (step === 'results'),
                            'bg-gray-200 text-gray-500': (step === 'upload' && i > 0) || (step === 'map' && i > 1),
                        }">{{ i + 1 }}</div>
                    <span class="ml-1.5 text-xs font-bold text-gray-600 hidden sm:inline">{{ s }}</span>
                    <div v-if="i < 2" class="w-8 h-0.5 bg-gray-200 ml-2"></div>
                </div>
            </div>

            <!-- Error Banner -->
            <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">{{ error }}</div>

            <!-- ═══════ STEP 1: UPLOAD ═══════════════════════════════════ -->
            <div v-if="step === 'upload'" class="space-y-6">
                <div class="bg-white rounded-xl shadow-sm border p-6 space-y-6">
                    <div>
                        <h3 class="text-lg font-bold text-gray-800">Upload Result Sheet</h3>
                        <p class="text-sm text-gray-500">විභාග දෙපාර්තමේන්තුවේ ප්‍රතිඵල පත්‍රය CSV ආකෘතියෙන් upload කරන්න.</p>
                        <p class="text-sm text-gray-400 mt-1">Upload the official result sheet from the Department of Examinations as a CSV file.</p>
                    </div>

                    <!-- Exam Type -->
                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-3">විභාග වර්ගය / Exam Type</label>
                        <div class="flex gap-4">
                            <label class="flex items-center cursor-pointer p-4 rounded-xl border-2 transition-all flex-1" :class="examType === 'ol' ? 'border-[#2c5f2d] bg-green-50' : 'border-gray-200 hover:border-gray-300'">
                                <input type="radio" v-model="examType" value="ol" class="w-4 h-4 text-[#2c5f2d]">
                                <div class="ml-3">
                                    <span class="text-sm font-bold text-gray-800">සා/පෙළ ප්‍රතිඵල / O/L Results</span>
                                    <p class="text-xs text-gray-500 mt-0.5">S6 සුදුසුකම්, C3 සුදුසුකම්, A ගණන, විෂය විශ්ලේෂණය</p>
                                </div>
                            </label>
                            <label class="flex items-center cursor-pointer p-4 rounded-xl border-2 transition-all flex-1" :class="examType === 'al' ? 'border-amber-500 bg-amber-50' : 'border-gray-200 hover:border-gray-300'">
                                <input type="radio" v-model="examType" value="al" class="w-4 h-4 text-amber-600">
                                <div class="ml-3">
                                    <span class="text-sm font-bold text-gray-800">උ/පෙළ ප්‍රතිඵල / A/L Results</span>
                                    <p class="text-xs text-gray-500 mt-0.5">Z-Score, Rank, විශ්වවිද්‍යාල සුදුසුකම්</p>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- File Upload -->
                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-2">CSV ගොනුව තෝරන්න / Select CSV File</label>
                        <input type="file" accept=".csv,.txt" @change="selectFile" :disabled="loading"
                            class="w-full text-sm text-gray-500 file:mr-4 file:py-2.5 file:px-5 file:rounded-xl file:border-0 file:text-sm file:font-bold file:bg-[#2c5f2d] file:text-white hover:file:bg-[#1e4420] disabled:opacity-50" />
                        <p class="text-xs text-gray-400 mt-2">පළමු පේළිය column headers විය යුතුය. ශ්‍රේණි: A, B, C, S, W. නොපැමිණි සඳහා AB යොදන්න.</p>
                    </div>

                    <div v-if="loading" class="flex items-center gap-2 text-sm text-gray-500">
                        <svg class="animate-spin h-4 w-4 text-[#2c5f2d]" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                        Parsing file...
                    </div>
                </div>

                <!-- How it works -->
                <div class="bg-white rounded-xl shadow-sm border p-6 space-y-4">
                    <h4 class="text-sm font-bold text-gray-800">මෙය ක්‍රියා කරන ආකාරය / How it works</h4>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Official format explanation -->
                        <div class="p-4 rounded-xl bg-green-50 border border-green-200">
                            <div class="flex items-center gap-2 mb-2">
                                <span class="w-6 h-6 rounded-full bg-green-600 text-white text-xs font-bold flex items-center justify-center">1</span>
                                <p class="text-sm font-bold text-green-800">නිල ප්‍රතිඵල පත්‍රයේ ආකෘතිය</p>
                            </div>
                            <p class="text-xs text-green-700 mb-2">විභාග දෙපාර්තමේන්තුවෙන් පාසලට ලැබෙන නිල ප්‍රතිඵල පත්‍රයේ එක් එක් විෂයය සඳහා <strong>විෂය කේතය + ශ්‍රේණිය</strong> ලෙස දත්ත ඇත.</p>
                            <p class="text-xs text-green-600 mb-3">The official result sheet from the Department of Examinations contains <strong>subject code + grade</strong> for each subject (e.g., 32S A = Mathematics grade A).</p>
                            <div class="bg-white rounded-lg p-2.5 font-mono text-[11px] text-green-800 overflow-x-auto">
                                <div>Index Number,Name,Religion,Language,English,Maths,...</div>
                                <div>23962860,Kamal,<strong>11S A</strong>,<strong>21 A</strong>,<strong>31 B</strong>,<strong>32S A</strong>,...</div>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-1">
                                <span class="text-[10px] bg-green-100 text-green-700 px-1.5 py-0.5 rounded font-bold">11 = බුද්ධ ධර්මය</span>
                                <span class="text-[10px] bg-green-100 text-green-700 px-1.5 py-0.5 rounded font-bold">21 = සිංහල</span>
                                <span class="text-[10px] bg-green-100 text-green-700 px-1.5 py-0.5 rounded font-bold">31 = English</span>
                                <span class="text-[10px] bg-green-100 text-green-700 px-1.5 py-0.5 rounded font-bold">32 = ගණිතය</span>
                                <span class="text-[10px] bg-green-100 text-green-700 px-1.5 py-0.5 rounded font-bold">34 = විද්‍යාව</span>
                                <span class="text-[10px] bg-green-100 text-green-700 px-1.5 py-0.5 rounded font-bold">33 = ඉතිහාසය</span>
                            </div>
                            <p class="text-[10px] text-green-600 mt-2">S = සිංහල මාධ්‍ය, T = දෙමළ මාධ්‍ය, E = ඉංග්‍රීසි මාධ්‍ය</p>
                        </div>

                        <!-- Simple format explanation -->
                        <div class="p-4 rounded-xl bg-blue-50 border border-blue-200">
                            <div class="flex items-center gap-2 mb-2">
                                <span class="w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center">2</span>
                                <p class="text-sm font-bold text-blue-800">සරල ශ්‍රේණි ආකෘතිය</p>
                            </div>
                            <p class="text-xs text-blue-700 mb-2">ඔබට විෂය කේත නොමැතිව, <strong>විෂය නම + ශ්‍රේණිය</strong> පමණක් ඇති සරල CSV ගොනුවක් ද upload කළ හැක.</p>
                            <p class="text-xs text-blue-600 mb-3">You can also upload a simple CSV with just <strong>subject names as column headers and grades</strong> (A, B, C, S, W) as values.</p>
                            <div class="bg-white rounded-lg p-2.5 font-mono text-[11px] text-blue-800 overflow-x-auto">
                                <div>Index Number,Name,Mathematics,Sinhala,English,Science</div>
                                <div>STU-001,Kamal,<strong>A</strong>,<strong>B</strong>,<strong>C</strong>,<strong>S</strong></div>
                            </div>
                            <p class="text-[10px] text-blue-500 mt-2">Column headers වල විෂය නම් සඳහන් කරන්න.</p>
                        </div>
                    </div>

                    <div class="p-3 bg-amber-50 border border-amber-200 rounded-lg">
                        <p class="text-xs text-amber-700"><strong>ස්වයංක්‍රිය හඳුනාගැනීම:</strong> ඔබේ ගොනුවේ විෂය කේත තිබේ නම්, පද්ධතිය ඒවා ස්වයංක්‍රියව හඳුනාගෙන විෂය නම් බවට පරිවර්තනය කරයි.</p>
                        <p class="text-xs text-amber-600 mt-0.5"><strong>Auto-detection:</strong> If your file contains subject codes, the system will automatically detect them and resolve to subject names.</p>
                    </div>
                </div>

                <!-- Download Sample Files -->
                <div class="bg-white rounded-xl shadow-sm border p-6">
                    <h4 class="text-sm font-bold text-gray-800 mb-1">නියැදි ගොනු බාගත කරන්න / Download Sample Files</h4>
                    <p class="text-xs text-gray-500 mb-4">පරීක්ෂා කිරීම සඳහා මෙම නියැදි CSV ගොනු බාගත කර upload කරන්න. / Download these sample CSV files to test the analysis.</p>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        <a href="/test-data/ol_results_with_codes.csv" download class="p-3 rounded-xl border-2 border-green-200 bg-green-50 hover:bg-green-100 transition-colors text-center group">
                            <p class="text-xs font-bold text-green-700 group-hover:text-green-800">සා/පෙළ (කේත සහිත)</p>
                            <p class="text-[10px] text-green-500 mt-0.5">O/L with subject codes</p>
                            <p class="text-[10px] text-green-400 mt-1">24 students, 9 subjects</p>
                        </a>
                        <a href="/test-data/ol_results_plain.csv" download class="p-3 rounded-xl border-2 border-blue-200 bg-blue-50 hover:bg-blue-100 transition-colors text-center group">
                            <p class="text-xs font-bold text-blue-700 group-hover:text-blue-800">සා/පෙළ (සරල)</p>
                            <p class="text-[10px] text-blue-500 mt-0.5">O/L plain grades</p>
                            <p class="text-[10px] text-blue-400 mt-1">24 students, 9 subjects</p>
                        </a>
                        <a href="/test-data/al_results_with_codes.csv" download class="p-3 rounded-xl border-2 border-green-200 bg-green-50 hover:bg-green-100 transition-colors text-center group">
                            <p class="text-xs font-bold text-green-700 group-hover:text-green-800">උ/පෙළ (කේත සහිත)</p>
                            <p class="text-[10px] text-green-500 mt-0.5">A/L with subject codes</p>
                            <p class="text-[10px] text-green-400 mt-1">20 students, 4 subjects</p>
                        </a>
                        <a href="/test-data/al_results_plain.csv" download class="p-3 rounded-xl border-2 border-blue-200 bg-blue-50 hover:bg-blue-100 transition-colors text-center group">
                            <p class="text-xs font-bold text-blue-700 group-hover:text-blue-800">උ/පෙළ (සරල)</p>
                            <p class="text-[10px] text-blue-500 mt-0.5">A/L plain grades</p>
                            <p class="text-[10px] text-blue-400 mt-1">20 students, 4 subjects</p>
                        </a>
                    </div>
                </div>
            </div>

            <!-- ═══════ STEP 2: COLUMN MAPPING ════════════════════════════ -->
            <div v-if="step === 'map'" class="space-y-6">
                <!-- Format Detection Banner -->
                <div v-if="detectedFormat === 'subject_code'" class="p-4 bg-green-50 border border-green-200 rounded-xl">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5 text-green-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <div>
                            <p class="text-sm font-bold text-green-700">විෂය කේත හඳුනාගන්නා ලදී / Subject codes detected</p>
                            <p class="text-xs text-green-600">ඔබේ දත්තවල විභාග දෙපාර්තමේන්තුවේ නිල විෂය කේත ඇත (උදා: 32 = ගණිතය). විශ්ලේෂණයේදී විෂය නම් ස්වයංක්‍රියව සකසනු ලැබේ.</p>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm border p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-bold text-gray-800">තීරු සිතියම්ගත කිරීම / Map Columns</h3>
                        <button @click="step = 'upload'" class="text-sm text-gray-500 hover:text-gray-700 underline">Back</button>
                    </div>
                    <p class="text-sm text-gray-500 mb-5">එක් එක් තීරුව නියෝජනය කරන දේ තෝරන්න. ඉතිරි තීරු විෂය ප්‍රතිඵල ලෙස සැළකේ. / Select which column represents each field.</p>

                    <!-- Index Number & Name selectors -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase mb-1.5">අංක අනු අංකය / Index Number Column <span class="text-red-500">*</span></label>
                            <select v-model="indexColumn" class="w-full rounded-lg border-gray-300 text-sm p-2 focus:ring-[#2c5f2d] focus:border-[#2c5f2d]">
                                <option value="">-- Select --</option>
                                <option v-for="h in headers" :key="h" :value="h">{{ h }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase mb-1.5">නම / Name Column <span class="text-gray-300">(optional)</span></label>
                            <select v-model="nameColumn" class="w-full rounded-lg border-gray-300 text-sm p-2 focus:ring-[#2c5f2d] focus:border-[#2c5f2d]">
                                <option value="">-- None --</option>
                                <option v-for="h in headers" :key="h" :value="h" :disabled="h === indexColumn">{{ h }}</option>
                            </select>
                        </div>
                    </div>

                    <!-- Subject columns toggle -->
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-2">විෂය තීරු / Subject Columns (toggle on/off)</label>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="h in availableSubjectHeaders" :key="h" @click="toggleSubject(h)"
                                class="px-3 py-1.5 rounded-full text-xs font-bold transition-all border"
                                :class="isSubject(h)
                                    ? 'bg-[#2c5f2d] text-white border-[#2c5f2d]'
                                    : 'bg-gray-100 text-gray-500 border-gray-200 hover:border-gray-400'">
                                {{ h }}
                            </button>
                        </div>
                        <p class="text-xs text-gray-400 mt-2">{{ subjectColumns.length }} subject(s) selected</p>
                    </div>
                </div>

                <!-- Preview Table -->
                <div class="bg-white rounded-xl shadow-sm border overflow-hidden">
                    <div class="p-4 border-b bg-gray-50">
                        <h4 class="text-sm font-bold text-gray-700">Preview ({{ totalRows }} total rows)</h4>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th v-for="h in headers" :key="h" class="px-3 py-2 text-left font-bold border-b"
                                        :class="{
                                            'text-[#2c5f2d] bg-green-50': h === indexColumn,
                                            'text-blue-600 bg-blue-50': h === nameColumn,
                                            'text-purple-600 bg-purple-50': isSubject(h),
                                            'text-gray-400': !isSubject(h) && h !== indexColumn && h !== nameColumn,
                                        }">
                                        {{ h }}
                                        <span v-if="h === indexColumn" class="text-[9px] ml-1 uppercase">(Index)</span>
                                        <span v-else-if="h === nameColumn" class="text-[9px] ml-1 uppercase">(Name)</span>
                                        <span v-else-if="isSubject(h)" class="text-[9px] ml-1 uppercase">(Subject)</span>
                                        <span v-else class="text-[9px] ml-1 text-gray-400">(skip)</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, idx) in preview" :key="idx" class="border-b border-gray-100">
                                    <td v-for="h in headers" :key="h" class="px-3 py-1.5"
                                        :class="{
                                            'font-bold text-[#2c5f2d]': h === indexColumn,
                                            'font-medium text-blue-700': h === nameColumn,
                                            'text-gray-400 italic': !isSubject(h) && h !== indexColumn && h !== nameColumn,
                                        }">
                                        <span v-if="isSubject(h) && row[h]" class="px-1.5 py-0.5 rounded text-xs font-bold"
                                            :class="{
                                                'bg-green-100 text-green-700': row[h]==='A' || row[h]?.endsWith?.('A'),
                                                'bg-blue-100 text-blue-700': row[h]==='B' || row[h]?.endsWith?.('B'),
                                                'bg-yellow-100 text-yellow-700': row[h]==='C' || row[h]?.endsWith?.('C'),
                                                'bg-orange-100 text-orange-700': row[h]==='S' || (row[h]?.endsWith?.('S') && row[h]?.length > 1 && !row[h]?.match?.(/^\d/)),
                                                'bg-red-100 text-red-700': row[h]==='W'||row[h]==='F',
                                                'bg-gray-100 text-gray-500': row[h]==='AB',
                                                'bg-purple-50 text-purple-700': row[h]?.match?.(/^\d{2}/)
                                            }">{{ row[h] }}</span>
                                        <span v-else>{{ row[h] || '-' }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Analyze button -->
                <div class="flex justify-end">
                    <button @click="analyze" :disabled="!indexColumn || subjectColumns.length === 0 || loading"
                        class="px-8 py-3 bg-[#2c5f2d] text-white rounded-xl text-sm font-bold hover:bg-[#1e4420] disabled:opacity-50 shadow-lg flex items-center">
                        <svg v-if="loading" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                        {{ loading ? 'Analyzing...' : 'Analyze Results' }}
                    </button>
                </div>
            </div>

            <!-- ═══════ STEP 3: RESULTS ═════════════════════════════════ -->
            <div v-if="step === 'results' && analysisResults" class="space-y-6">
                <!-- Header -->
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-lg font-bold text-gray-800">
                            {{ isOL ? 'G.C.E. O/L' : 'G.C.E. A/L' }} Result Analysis
                        </h3>
                        <p class="text-sm text-gray-500">{{ analysisResults.summary.total_students }} students analyzed across {{ analysisResults.subject_analysis.length }} subjects</p>
                    </div>
                    <button @click="resetAll" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-xl text-sm font-bold hover:bg-gray-200">New Analysis</button>
                </div>

                <!-- Subject Code Detection Info -->
                <div v-if="analysisResults.subject_code_usage && Object.keys(analysisResults.subject_code_usage).length > 0" class="p-3 bg-green-50 border border-green-200 rounded-xl">
                    <p class="text-xs font-bold text-green-700 mb-1">හඳුනාගත් විෂය කේත / Detected Subject Codes:</p>
                    <div class="flex flex-wrap gap-1.5">
                        <span v-for="(name, code) in analysisResults.subject_code_usage" :key="code"
                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-green-100 text-green-700">
                            {{ code }} = {{ name }}
                        </span>
                    </div>
                </div>

                <!-- Summary Cards -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div class="bg-white rounded-xl shadow-sm border p-4 text-center">
                        <p class="text-2xl font-bold text-gray-900">{{ analysisResults.summary.total_students }}</p>
                        <p class="text-xs text-gray-500 font-bold mt-1">Total Students</p>
                    </div>
                    <template v-if="isOL">
                        <div class="bg-green-50 rounded-xl shadow-sm border border-green-200 p-4 text-center">
                            <p class="text-2xl font-bold text-green-700">{{ analysisResults.summary.s6_qualifiers }}</p>
                            <p class="text-xs text-green-600 font-bold mt-1">S6 Qualifiers</p>
                            <p class="text-[10px] text-green-500">({{ analysisResults.summary.s6_percentage }}%)</p>
                        </div>
                        <div class="bg-blue-50 rounded-xl shadow-sm border border-blue-200 p-4 text-center">
                            <p class="text-2xl font-bold text-blue-700">{{ analysisResults.summary.c3_qualifiers }}</p>
                            <p class="text-xs text-blue-600 font-bold mt-1">C3 Qualifiers</p>
                            <p class="text-[10px] text-blue-500">({{ analysisResults.summary.c3_percentage }}%)</p>
                        </div>
                        <div class="bg-purple-50 rounded-xl shadow-sm border border-purple-200 p-4 text-center">
                            <p class="text-2xl font-bold text-purple-700">{{ analysisResults.summary.all_pass_count }}</p>
                            <p class="text-xs text-purple-600 font-bold mt-1">All Subjects Pass</p>
                            <p class="text-[10px] text-purple-500">({{ analysisResults.summary.all_pass_pct }}%)</p>
                        </div>
                    </template>
                    <template v-if="isAL">
                        <div class="bg-amber-50 rounded-xl shadow-sm border border-amber-200 p-4 text-center">
                            <p class="text-2xl font-bold text-amber-700">{{ analysisResults.summary.top_z_score }}</p>
                            <p class="text-xs text-amber-600 font-bold mt-1">Top Z-Score</p>
                        </div>
                        <div class="bg-green-50 rounded-xl shadow-sm border border-green-200 p-4 text-center">
                            <p class="text-2xl font-bold text-green-700">{{ analysisResults.summary.eligible_count }}</p>
                            <p class="text-xs text-green-600 font-bold mt-1">University Eligible</p>
                            <p class="text-[10px] text-green-500">({{ analysisResults.summary.eligible_pct }}%)</p>
                        </div>
                        <div class="bg-white rounded-xl shadow-sm border p-4 text-center">
                            <p class="text-2xl font-bold text-purple-600">{{ analysisResults.subject_analysis.length }}</p>
                            <p class="text-xs text-gray-500 font-bold mt-1">Subjects</p>
                        </div>
                    </template>
                </div>

                <!-- Tabs -->
                <div class="flex gap-1 bg-gray-100 rounded-xl p-1 w-fit">
                    <button @click="activeTab = 'overview'" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors" :class="activeTab === 'overview' ? 'bg-white text-[#2c5f2d] shadow-sm' : 'text-gray-500 hover:text-gray-700'">සාරාංශය</button>
                    <button @click="activeTab = 'students'" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors" :class="activeTab === 'students' ? 'bg-white text-[#2c5f2d] shadow-sm' : 'text-gray-500 hover:text-gray-700'">සිසුන්ගේ ප්‍රතිඵල</button>
                    <button @click="activeTab = 'subjects'" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors" :class="activeTab === 'subjects' ? 'bg-white text-[#2c5f2d] shadow-sm' : 'text-gray-500 hover:text-gray-700'">විෂය විශ්ලේෂණය</button>
                    <button @click="activeTab = 'zonal'" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors" :class="activeTab === 'zonal' ? 'bg-white text-[#2c5f2d] shadow-sm' : 'text-gray-500 hover:text-gray-700'">කලාප වාර්තාව</button>
                </div>

                <!-- ═══ TAB: OVERVIEW ═══ -->
                <div v-if="activeTab === 'overview'" class="space-y-6">
                    <!-- A-Grade Distribution -->
                    <div class="bg-white rounded-xl shadow-sm border p-6">
                        <h4 class="text-sm font-bold text-gray-800 mb-4">A-Grade Distribution</h4>
                        <div class="grid grid-cols-5 md:grid-cols-10 gap-2">
                            <template v-if="isOL">
                                <div v-for="i in 10" :key="i" class="text-center p-2 rounded-lg"
                                    :class="analysisResults.summary.exact_a_distribution?.[(10-i)+'A'] > 0 ? 'bg-green-50 border border-green-200' : 'bg-gray-50 border border-gray-100'">
                                    <p class="text-lg font-bold" :class="analysisResults.summary.exact_a_distribution?.[(10-i)+'A'] > 0 ? 'text-green-700' : 'text-gray-300'">
                                        {{ analysisResults.summary.exact_a_distribution?.[(10-i)+'A'] || 0 }}
                                    </p>
                                    <p class="text-[10px] font-bold text-gray-500">{{ 10-i }}A</p>
                                </div>
                            </template>
                            <template v-if="isAL">
                                <div v-for="i in 4" :key="i" class="text-center p-3 rounded-lg"
                                    :class="analysisResults.summary.a_distribution?.[(4-i)+'A'] > 0 ? 'bg-green-50 border border-green-200' : 'bg-gray-50 border border-gray-100'">
                                    <p class="text-xl font-bold" :class="analysisResults.summary.a_distribution?.[(4-i)+'A'] > 0 ? 'text-green-700' : 'text-gray-300'">
                                        {{ analysisResults.summary.a_distribution?.[(4-i)+'A'] || 0 }}
                                    </p>
                                    <p class="text-xs font-bold text-gray-500">{{ 4-i }}A</p>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- O/L: Qualification Summary -->
                    <div v-if="isOL" class="bg-white rounded-xl shadow-sm border p-6">
                        <h4 class="text-sm font-bold text-gray-800 mb-4">Qualification Summary</h4>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div class="p-4 rounded-xl bg-green-50 border border-green-200 text-center">
                                <p class="text-2xl font-bold text-green-700">{{ analysisResults.summary.s6_qualifiers }}</p>
                                <p class="text-xs text-green-600 font-bold">S6+ (6 Passes)</p>
                                <div class="mt-2 h-2 bg-green-200 rounded-full overflow-hidden">
                                    <div class="h-full bg-green-500 rounded-full" :style="{width: analysisResults.summary.s6_percentage + '%'}"></div>
                                </div>
                                <p class="text-[10px] text-green-500 mt-1">{{ analysisResults.summary.s6_percentage }}%</p>
                            </div>
                            <div class="p-4 rounded-xl bg-blue-50 border border-blue-200 text-center">
                                <p class="text-2xl font-bold text-blue-700">{{ analysisResults.summary.c3_qualifiers }}</p>
                                <p class="text-xs text-blue-600 font-bold">C3+ (3 Credits)</p>
                                <div class="mt-2 h-2 bg-blue-200 rounded-full overflow-hidden">
                                    <div class="h-full bg-blue-500 rounded-full" :style="{width: analysisResults.summary.c3_percentage + '%'}"></div>
                                </div>
                                <p class="text-[10px] text-blue-500 mt-1">{{ analysisResults.summary.c3_percentage }}%</p>
                            </div>
                            <div class="p-4 rounded-xl bg-purple-50 border border-purple-200 text-center">
                                <p class="text-2xl font-bold text-purple-700">{{ analysisResults.summary.all_pass_count }}</p>
                                <p class="text-xs text-purple-600 font-bold">All Pass</p>
                                <div class="mt-2 h-2 bg-purple-200 rounded-full overflow-hidden">
                                    <div class="h-full bg-purple-500 rounded-full" :style="{width: analysisResults.summary.all_pass_pct + '%'}"></div>
                                </div>
                                <p class="text-[10px] text-purple-500 mt-1">{{ analysisResults.summary.all_pass_pct }}%</p>
                            </div>
                            <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-center">
                                <p class="text-2xl font-bold text-amber-700">{{ analysisResults.summary.all_abc_count }}</p>
                                <p class="text-xs text-amber-600 font-bold">All A/B/C</p>
                                <div class="mt-2 h-2 bg-amber-200 rounded-full overflow-hidden">
                                    <div class="h-full bg-amber-500 rounded-full" :style="{width: analysisResults.summary.all_abc_pct + '%'}"></div>
                                </div>
                                <p class="text-[10px] text-amber-500 mt-1">{{ analysisResults.summary.all_abc_pct }}%</p>
                            </div>
                        </div>
                    </div>

                    <!-- Subject Performance Overview Table -->
                    <div class="bg-white rounded-xl shadow-sm border overflow-hidden">
                        <div class="p-4 border-b bg-gray-50">
                            <h4 class="text-sm font-bold text-gray-700">Subject-wise Performance Summary</h4>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-xs">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-3 py-2.5 text-left font-bold text-gray-500">Subject</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-gray-500">Total</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-green-600">A</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-blue-600">B</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-yellow-600">C</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-orange-600">S</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-red-600">W</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-gray-500">Pass %</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-gray-500">Fail %</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="sa in analysisResults.subject_analysis" :key="sa.subject" class="hover:bg-gray-50">
                                        <td class="px-3 py-2 font-bold text-gray-800">
                                            {{ sa.subject }}
                                            <span v-if="sa.code" class="text-[10px] text-gray-400 ml-1">({{ sa.code }})</span>
                                        </td>
                                        <td class="px-2 py-2 text-center text-gray-600">{{ sa.total }}</td>
                                        <td class="px-2 py-2 text-center">
                                            <span class="font-bold text-green-700">{{ sa.a_count }}</span>
                                            <span class="text-[10px] text-green-500 ml-0.5">({{ sa.a_pct }}%)</span>
                                        </td>
                                        <td class="px-2 py-2 text-center">
                                            <span class="font-bold text-blue-700">{{ sa.b_count }}</span>
                                            <span class="text-[10px] text-blue-500 ml-0.5">({{ sa.b_pct }}%)</span>
                                        </td>
                                        <td class="px-2 py-2 text-center">
                                            <span class="font-bold text-yellow-700">{{ sa.c_count }}</span>
                                            <span class="text-[10px] text-yellow-500 ml-0.5">({{ sa.c_pct }}%)</span>
                                        </td>
                                        <td class="px-2 py-2 text-center">
                                            <span class="font-bold text-orange-700">{{ sa.s_count }}</span>
                                            <span class="text-[10px] text-orange-500 ml-0.5">({{ sa.s_pct }}%)</span>
                                        </td>
                                        <td class="px-2 py-2 text-center">
                                            <span class="font-bold text-red-700">{{ sa.w_count }}</span>
                                            <span class="text-[10px] text-red-500 ml-0.5">({{ sa.w_pct }}%)</span>
                                        </td>
                                        <td class="px-2 py-2 text-center">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                                :class="sa.pass_rate >= 80 ? 'bg-green-100 text-green-700' : sa.pass_rate >= 50 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'">
                                                {{ sa.pass_rate }}%
                                            </span>
                                        </td>
                                        <td class="px-2 py-2 text-center">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-50 text-red-600">
                                                {{ sa.fail_rate }}%
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ═══ TAB: STUDENT RESULTS ═══ -->
                <div v-if="activeTab === 'students'" class="bg-white rounded-xl shadow-sm border overflow-x-auto">
                    <table class="min-w-full text-sm divide-y divide-gray-100">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-3 text-left text-xs font-bold text-gray-500 uppercase">Rank</th>
                                <th class="px-3 py-3 text-left text-xs font-bold text-gray-500 uppercase">Index No</th>
                                <th class="px-3 py-3 text-left text-xs font-bold text-gray-500 uppercase min-w-[120px]">Name</th>
                                <th v-for="subj in resolvedSubjectNames" :key="subj" class="px-2 py-3 text-center text-xs font-bold text-gray-500 uppercase whitespace-nowrap">
                                    {{ subj.length > 12 ? subj.substring(0,11) + '..' : subj }}
                                </th>
                                <th v-if="isOL" class="px-2 py-3 text-center text-xs font-bold text-green-600 uppercase">A's</th>
                                <th v-if="isOL" class="px-3 py-3 text-center text-xs font-bold text-green-600 uppercase">S6</th>
                                <th v-if="isOL" class="px-3 py-3 text-center text-xs font-bold text-blue-600 uppercase">C3</th>
                                <th v-if="isAL" class="px-3 py-3 text-center text-xs font-bold text-amber-600 uppercase">Avg Z</th>
                                <th v-if="isAL" class="px-2 py-3 text-center text-xs font-bold text-green-600 uppercase">Eligible</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="student in analysisResults.students" :key="student.index_number" class="hover:bg-gray-50">
                                <td class="px-3 py-2.5 text-xs font-bold text-gray-400">{{ student.rank }}</td>
                                <td class="px-3 py-2.5 text-xs font-mono text-gray-700">{{ student.index_number }}</td>
                                <td class="px-3 py-2.5 text-xs font-bold text-gray-900">{{ student.name || '-' }}</td>
                                <!-- Subject grade badges -->
                                <td v-for="subj in resolvedSubjectNames" :key="subj" class="px-2 py-2.5 text-center">
                                    <span v-if="student.subjects[subj]" class="inline-flex items-center justify-center w-7 h-7 rounded-full text-xs font-bold" :class="gradeColors[student.subjects[subj]] || 'bg-gray-100 text-gray-500'">{{ student.subjects[subj] }}</span>
                                    <span v-else class="text-gray-300">-</span>
                                </td>
                                <!-- O/L columns -->
                                <td v-if="isOL" class="px-2 py-2.5 text-center">
                                    <span class="inline-flex items-center justify-center w-8 h-7 rounded text-xs font-bold" :class="student.a_count > 0 ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-400'">{{ student.a_count }}</span>
                                </td>
                                <td v-if="isOL" class="px-3 py-2.5 text-center">
                                    <span class="inline-flex items-center justify-center w-8 h-7 rounded text-xs font-bold" :class="student.qualifies_s6 ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'">{{ student.s6 }}</span>
                                </td>
                                <td v-if="isOL" class="px-3 py-2.5 text-center">
                                    <span class="inline-flex items-center justify-center w-8 h-7 rounded text-xs font-bold" :class="student.qualifies_c3 ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500'">{{ student.c3 }}</span>
                                </td>
                                <!-- A/L columns -->
                                <td v-if="isAL" class="px-3 py-2.5 text-center">
                                    <span class="text-xs font-bold" :class="student.avg_z_score >= 0 ? 'text-green-600' : 'text-red-600'">{{ student.avg_z_score }}</span>
                                </td>
                                <td v-if="isAL" class="px-2 py-2.5 text-center">
                                    <span class="inline-flex items-center justify-center px-2 h-6 rounded text-[10px] font-bold" :class="student.eligible ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-600'">
                                        {{ student.eligible ? 'Yes' : 'No' }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- ═══ TAB: SUBJECT ANALYSIS ═══ -->
                <div v-if="activeTab === 'subjects'" class="space-y-4">
                    <div v-for="sa in analysisResults.subject_analysis" :key="sa.subject" class="bg-white rounded-xl shadow-sm border p-5">
                        <div class="flex items-center justify-between mb-3">
                            <div>
                                <h4 class="font-bold text-gray-800">{{ sa.subject }}</h4>
                                <span v-if="sa.code" class="text-[10px] text-gray-400">Code: {{ sa.code }}</span>
                            </div>
                            <span class="px-3 py-1 rounded-full text-xs font-bold" :class="sa.pass_rate >= 80 ? 'bg-green-100 text-green-700' : sa.pass_rate >= 50 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'">
                                {{ sa.pass_rate }}% Pass Rate
                            </span>
                        </div>

                        <!-- Stats row with counts and percentages -->
                        <div class="grid grid-cols-5 gap-3 mb-3">
                            <div class="text-center p-2 rounded-lg bg-green-50">
                                <p class="text-sm font-bold text-green-600">{{ sa.a_count }}</p>
                                <p class="text-[10px] text-green-500 font-bold">A ({{ sa.a_pct }}%)</p>
                            </div>
                            <div class="text-center p-2 rounded-lg bg-blue-50">
                                <p class="text-sm font-bold text-blue-600">{{ sa.b_count }}</p>
                                <p class="text-[10px] text-blue-500 font-bold">B ({{ sa.b_pct }}%)</p>
                            </div>
                            <div class="text-center p-2 rounded-lg bg-yellow-50">
                                <p class="text-sm font-bold text-yellow-600">{{ sa.c_count }}</p>
                                <p class="text-[10px] text-yellow-500 font-bold">C ({{ sa.c_pct }}%)</p>
                            </div>
                            <div class="text-center p-2 rounded-lg bg-orange-50">
                                <p class="text-sm font-bold text-orange-600">{{ sa.s_count }}</p>
                                <p class="text-[10px] text-orange-500 font-bold">S ({{ sa.s_pct }}%)</p>
                            </div>
                            <div class="text-center p-2 rounded-lg bg-red-50">
                                <p class="text-sm font-bold text-red-600">{{ sa.w_count }}</p>
                                <p class="text-[10px] text-red-500 font-bold">W ({{ sa.w_pct }}%)</p>
                            </div>
                        </div>

                        <!-- Grade distribution bar -->
                        <div class="flex h-6 rounded-lg overflow-hidden">
                            <div v-if="sa.a_count" class="bg-green-500 flex items-center justify-center text-[10px] font-bold text-white" :style="{ width: (sa.a_count / sa.total * 100) + '%' }">A</div>
                            <div v-if="sa.b_count" class="bg-blue-500 flex items-center justify-center text-[10px] font-bold text-white" :style="{ width: (sa.b_count / sa.total * 100) + '%' }">B</div>
                            <div v-if="sa.c_count" class="bg-yellow-500 flex items-center justify-center text-[10px] font-bold text-white" :style="{ width: (sa.c_count / sa.total * 100) + '%' }">C</div>
                            <div v-if="sa.s_count" class="bg-orange-500 flex items-center justify-center text-[10px] font-bold text-white" :style="{ width: (sa.s_count / sa.total * 100) + '%' }">S</div>
                            <div v-if="sa.w_count" class="bg-red-500 flex items-center justify-center text-[10px] font-bold text-white" :style="{ width: (sa.w_count / sa.total * 100) + '%' }">W</div>
                        </div>

                        <!-- Pass/Fail summary -->
                        <div class="mt-3 flex items-center gap-4 text-xs">
                            <span class="text-gray-500">Total: <strong class="text-gray-700">{{ sa.total }}</strong></span>
                            <span class="text-green-600">Pass: <strong>{{ sa.pass_count }}</strong> ({{ sa.pass_rate }}%)</span>
                            <span class="text-red-600">Fail: <strong>{{ sa.fail_count }}</strong> ({{ sa.fail_rate }}%)</span>
                        </div>

                        <!-- A/L: show mean and std dev -->
                        <div v-if="isAL && analysisResults.subject_stats && analysisResults.subject_stats[sa.subject]" class="mt-2 flex gap-4 text-xs text-gray-500">
                            <span>Mean: <strong class="text-gray-700">{{ analysisResults.subject_stats[sa.subject].mean }}</strong></span>
                            <span>Std Dev: <strong class="text-gray-700">{{ analysisResults.subject_stats[sa.subject].stddev }}</strong></span>
                        </div>
                    </div>
                </div>

                <!-- ═══ TAB: ZONAL REPORT ═══ -->
                <div v-if="activeTab === 'zonal' && analysisResults.zonal_summary" class="space-y-6">
                    <!-- Performance Tiers (A-count distribution) -->
                    <div class="bg-white rounded-xl shadow-sm border p-6">
                        <h4 class="text-sm font-bold text-gray-800 mb-1">Performance Tiers — A-Grade Distribution</h4>
                        <p class="text-xs text-gray-400 mb-4">Number of students who obtained exactly N "A" grades</p>
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-xs">
                                <thead>
                                    <tr class="bg-gray-50">
                                        <th class="px-3 py-2 text-left font-bold text-gray-500">Tier</th>
                                        <th class="px-3 py-2 text-center font-bold text-gray-500">Count</th>
                                        <th class="px-3 py-2 text-center font-bold text-gray-500">Percentage</th>
                                        <th class="px-3 py-2 text-left font-bold text-gray-500 w-1/2">Distribution</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="tier in analysisResults.zonal_summary.performance_tiers" :key="tier.label" class="hover:bg-gray-50">
                                        <td class="px-3 py-2.5 font-bold text-gray-800">{{ tier.label }}</td>
                                        <td class="px-3 py-2.5 text-center font-bold" :class="tier.count > 0 ? 'text-green-700' : 'text-gray-400'">{{ tier.count }}</td>
                                        <td class="px-3 py-2.5 text-center text-gray-600">{{ tier.pct }}%</td>
                                        <td class="px-3 py-2.5">
                                            <div class="h-5 bg-gray-100 rounded-full overflow-hidden">
                                                <div class="h-full rounded-full transition-all" :class="tier.count > 0 ? 'bg-green-500' : 'bg-gray-200'" :style="{width: Math.max(tier.pct, tier.count > 0 ? 2 : 0) + '%'}"></div>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Qualification Summary -->
                    <div class="bg-white rounded-xl shadow-sm border p-6">
                        <h4 class="text-sm font-bold text-gray-800 mb-4">Qualification Summary</h4>
                        <div class="space-y-3">
                            <div v-for="q in analysisResults.zonal_summary.qualification" :key="q.label_en" class="flex items-center justify-between p-3 rounded-lg bg-gray-50 border">
                                <div>
                                    <p class="text-sm font-bold text-gray-800">{{ q.label_en }}</p>
                                    <p class="text-xs text-gray-500">{{ q.label }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-xl font-bold text-[#2c5f2d]">{{ q.count }}</p>
                                    <p class="text-xs text-gray-500">{{ q.pct }}%</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Subject-wise Zonal Report Table -->
                    <div class="bg-white rounded-xl shadow-sm border overflow-hidden">
                        <div class="p-4 border-b bg-gray-50">
                            <h4 class="text-sm font-bold text-gray-700">Subject-wise Performance Report (Zonal Format)</h4>
                            <p class="text-xs text-gray-400">Detailed breakdown by subject — suitable for Zonal/Provincial Education Office reports</p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-xs">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-3 py-2.5 text-left font-bold text-gray-600 border-b">Subject</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-gray-600 border-b">Code</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-gray-600 border-b">Sat</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-green-700 border-b bg-green-50">A</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-green-600 border-b bg-green-50">A%</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-blue-700 border-b bg-blue-50">B</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-blue-600 border-b bg-blue-50">B%</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-yellow-700 border-b bg-yellow-50">C</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-yellow-600 border-b bg-yellow-50">C%</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-orange-700 border-b bg-orange-50">S</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-orange-600 border-b bg-orange-50">S%</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-red-700 border-b bg-red-50">W</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-red-600 border-b bg-red-50">W%</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-[#2c5f2d] border-b">Pass</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-[#2c5f2d] border-b">Pass%</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-red-600 border-b">Fail</th>
                                        <th class="px-2 py-2.5 text-center font-bold text-red-600 border-b">Fail%</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="sp in analysisResults.zonal_summary.subject_performance" :key="sp.subject" class="hover:bg-gray-50">
                                        <td class="px-3 py-2 font-bold text-gray-800 whitespace-nowrap">{{ sp.subject }}</td>
                                        <td class="px-2 py-2 text-center text-gray-400 font-mono">{{ sp.code || '-' }}</td>
                                        <td class="px-2 py-2 text-center font-bold text-gray-700">{{ sp.total }}</td>
                                        <td class="px-2 py-2 text-center font-bold text-green-700 bg-green-50/50">{{ sp.a_count }}</td>
                                        <td class="px-2 py-2 text-center text-green-600 bg-green-50/50">{{ sp.a_pct }}</td>
                                        <td class="px-2 py-2 text-center font-bold text-blue-700 bg-blue-50/50">{{ sp.b_count }}</td>
                                        <td class="px-2 py-2 text-center text-blue-600 bg-blue-50/50">{{ sp.b_pct }}</td>
                                        <td class="px-2 py-2 text-center font-bold text-yellow-700 bg-yellow-50/50">{{ sp.c_count }}</td>
                                        <td class="px-2 py-2 text-center text-yellow-600 bg-yellow-50/50">{{ sp.c_pct }}</td>
                                        <td class="px-2 py-2 text-center font-bold text-orange-700 bg-orange-50/50">{{ sp.s_count }}</td>
                                        <td class="px-2 py-2 text-center text-orange-600 bg-orange-50/50">{{ sp.s_pct }}</td>
                                        <td class="px-2 py-2 text-center font-bold text-red-700 bg-red-50/50">{{ sp.w_count }}</td>
                                        <td class="px-2 py-2 text-center text-red-600 bg-red-50/50">{{ sp.w_pct }}</td>
                                        <td class="px-2 py-2 text-center font-bold text-[#2c5f2d]">{{ sp.pass_count }}</td>
                                        <td class="px-2 py-2 text-center">
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold"
                                                :class="sp.pass_rate >= 80 ? 'bg-green-100 text-green-700' : sp.pass_rate >= 50 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'">
                                                {{ sp.pass_rate }}%
                                            </span>
                                        </td>
                                        <td class="px-2 py-2 text-center font-bold text-red-600">{{ sp.fail_count }}</td>
                                        <td class="px-2 py-2 text-center text-red-500">{{ sp.fail_rate }}%</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- A/L: Z-Score detail table (shown under Students tab) -->
                <div v-if="isAL && activeTab === 'students'" class="bg-white rounded-xl shadow-sm border overflow-x-auto">
                    <div class="p-4 border-b bg-amber-50">
                        <h4 class="text-sm font-bold text-amber-800">Z-Score Breakdown</h4>
                        <p class="text-xs text-amber-600">Z-score = (Student marks - Subject mean) / Subject std deviation. Positive = above average.</p>
                    </div>
                    <table class="min-w-full text-xs">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left font-bold text-gray-500">Rank</th>
                                <th class="px-3 py-2 text-left font-bold text-gray-500">Student</th>
                                <th v-for="subj in resolvedSubjectNames" :key="subj" class="px-2 py-2 text-center font-bold text-gray-500 whitespace-nowrap">{{ subj.length > 12 ? subj.substring(0,11)+'..' : subj }}</th>
                                <th class="px-3 py-2 text-center font-bold text-amber-600">Avg Z</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="student in analysisResults.students" :key="student.index_number" class="hover:bg-gray-50">
                                <td class="px-3 py-2 font-bold text-gray-700">{{ student.rank }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ student.name || student.index_number }}</td>
                                <td v-for="subj in resolvedSubjectNames" :key="subj" class="px-2 py-2 text-center">
                                    <span v-if="student.z_scores && student.z_scores[subj] !== null && student.z_scores[subj] !== undefined" class="font-bold" :class="student.z_scores[subj] >= 0 ? 'text-green-600' : 'text-red-600'">{{ student.z_scores[subj] }}</span>
                                    <span v-else class="text-gray-300">-</span>
                                </td>
                                <td class="px-3 py-2 text-center font-bold" :class="student.avg_z_score >= 0 ? 'text-green-600' : 'text-red-600'">{{ student.avg_z_score }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
