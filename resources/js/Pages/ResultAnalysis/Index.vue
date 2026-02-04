<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

// ─── State ─────────────────────────────────────────────────────
const step = ref('upload'); // upload | map | results
const examType = ref('ol');
const loading = ref(false);
const error = ref('');

// Uploaded file data
const headers = ref([]);
const preview = ref([]);
const totalRows = ref(0);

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

const nonSubjectColumns = computed(() => {
    return [indexColumn.value, nameColumn.value].filter(Boolean);
});

const availableSubjectHeaders = computed(() => {
    return headers.value.filter(h => h !== indexColumn.value && h !== nameColumn.value);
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
    indexColumn.value = '';
    nameColumn.value = '';
    subjectColumns.value = [];
    analysisResults.value = null;
    error.value = '';
};

// ─── Computed for results display ──────────────────────────────
const isOL = computed(() => analysisResults.value?.type === 'ol');
const isAL = computed(() => analysisResults.value?.type === 'al');
const activeTab = ref('students'); // students | subjects
</script>

<template>
    <Head title="Result Sheet Analysis" />
    <AuthenticatedLayout>
        <template #header>Result Sheet Analysis</template>

        <div class="max-w-6xl mx-auto py-6 space-y-6">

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
            <div v-if="step === 'upload'" class="bg-white rounded-xl shadow-sm border p-6 space-y-6">
                <div>
                    <h3 class="text-lg font-bold text-gray-800">Upload Result Sheet</h3>
                    <p class="text-sm text-gray-500">Upload the result sheet from the Education Department (CSV format). You can save Excel files as CSV before uploading.</p>
                </div>

                <!-- Exam Type -->
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-3">Exam Type</label>
                    <div class="flex gap-4">
                        <label class="flex items-center cursor-pointer p-3 rounded-xl border-2 transition-all" :class="examType === 'ol' ? 'border-purple-500 bg-purple-50' : 'border-gray-200 hover:border-gray-300'">
                            <input type="radio" v-model="examType" value="ol" class="w-4 h-4 text-purple-600">
                            <div class="ml-3">
                                <span class="text-sm font-bold text-gray-800">O/L Results</span>
                                <p class="text-xs text-gray-500">Ordinary Level — S6 & C3 analysis</p>
                            </div>
                        </label>
                        <label class="flex items-center cursor-pointer p-3 rounded-xl border-2 transition-all" :class="examType === 'al' ? 'border-amber-500 bg-amber-50' : 'border-gray-200 hover:border-gray-300'">
                            <input type="radio" v-model="examType" value="al" class="w-4 h-4 text-amber-600">
                            <div class="ml-3">
                                <span class="text-sm font-bold text-gray-800">A/L Results</span>
                                <p class="text-xs text-gray-500">Advanced Level — Z-Score & Rank</p>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- File Upload -->
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-2">Select CSV File</label>
                    <input type="file" accept=".csv,.txt" @change="selectFile" :disabled="loading"
                        class="w-full text-sm text-gray-500 file:mr-4 file:py-2.5 file:px-5 file:rounded-xl file:border-0 file:text-sm file:font-bold file:bg-[#2c5f2d] file:text-white hover:file:bg-[#1e4420] disabled:opacity-50" />
                    <p class="text-xs text-gray-400 mt-2">First row must be column headers. Grades: A, B, C, S, W. Use AB for absent.</p>
                </div>

                <!-- Sample Format -->
                <div class="bg-gray-50 rounded-lg border p-4">
                    <p class="text-xs font-bold text-gray-600 mb-2">Expected CSV format:</p>
                    <div class="font-mono text-xs text-gray-600 whitespace-pre">Index Number,Name,Mathematics,Sinhala,English,Science
STU-001,Kamal Perera,A,B,C,S
STU-002,Sanduni Silva,B,A,W,A</div>
                </div>

                <div v-if="loading" class="flex items-center gap-2 text-sm text-gray-500">
                    <svg class="animate-spin h-4 w-4 text-[#2c5f2d]" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                    Parsing file...
                </div>
            </div>

            <!-- ═══════ STEP 2: COLUMN MAPPING ════════════════════════════ -->
            <div v-if="step === 'map'" class="space-y-6">
                <div class="bg-white rounded-xl shadow-sm border p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-bold text-gray-800">Map Columns</h3>
                        <button @click="step = 'upload'" class="text-sm text-gray-500 hover:text-gray-700 underline">Back</button>
                    </div>
                    <p class="text-sm text-gray-500 mb-5">Select which column represents each field. The remaining columns will be treated as subject results.</p>

                    <!-- Index Number & Name selectors -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase mb-1.5">Index Number Column <span class="text-red-500">*</span></label>
                            <select v-model="indexColumn" class="w-full rounded-lg border-gray-300 text-sm p-2 focus:ring-[#2c5f2d] focus:border-[#2c5f2d]">
                                <option value="">-- Select --</option>
                                <option v-for="h in headers" :key="h" :value="h">{{ h }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase mb-1.5">Name Column <span class="text-gray-300">(optional)</span></label>
                            <select v-model="nameColumn" class="w-full rounded-lg border-gray-300 text-sm p-2 focus:ring-[#2c5f2d] focus:border-[#2c5f2d]">
                                <option value="">-- None --</option>
                                <option v-for="h in headers" :key="h" :value="h" :disabled="h === indexColumn">{{ h }}</option>
                            </select>
                        </div>
                    </div>

                    <!-- Subject columns toggle -->
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-2">Subject Columns (toggle on/off)</label>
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
                                        <span v-if="isSubject(h) && row[h]" class="px-1.5 py-0.5 rounded text-xs font-bold" :class="{ 'bg-green-100 text-green-700': row[h]==='A', 'bg-blue-100 text-blue-700': row[h]==='B', 'bg-yellow-100 text-yellow-700': row[h]==='C', 'bg-orange-100 text-orange-700': row[h]==='S', 'bg-red-100 text-red-700': row[h]==='W'||row[h]==='F', 'bg-gray-100 text-gray-500': row[h]==='AB' }">{{ row[h] }}</span>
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
                            {{ isOL ? 'O/L' : 'A/L' }} Result Analysis
                        </h3>
                        <p class="text-sm text-gray-500">{{ analysisResults.summary.total_students }} students analyzed across {{ analysisResults.subject_analysis.length }} subjects</p>
                    </div>
                    <button @click="resetAll" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-xl text-sm font-bold hover:bg-gray-200">New Analysis</button>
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
                            <p class="text-[10px] text-green-500">({{ analysisResults.summary.s6_percentage }}% — 6+ subjects S or above)</p>
                        </div>
                        <div class="bg-blue-50 rounded-xl shadow-sm border border-blue-200 p-4 text-center">
                            <p class="text-2xl font-bold text-blue-700">{{ analysisResults.summary.c3_qualifiers }}</p>
                            <p class="text-xs text-blue-600 font-bold mt-1">C3 Qualifiers</p>
                            <p class="text-[10px] text-blue-500">({{ analysisResults.summary.c3_percentage }}% — 3+ subjects C or above)</p>
                        </div>
                    </template>
                    <template v-if="isAL">
                        <div class="bg-amber-50 rounded-xl shadow-sm border border-amber-200 p-4 text-center">
                            <p class="text-2xl font-bold text-amber-700">{{ analysisResults.summary.top_z_score }}</p>
                            <p class="text-xs text-amber-600 font-bold mt-1">Top Z-Score</p>
                        </div>
                    </template>
                    <div class="bg-white rounded-xl shadow-sm border p-4 text-center">
                        <p class="text-2xl font-bold text-purple-600">{{ analysisResults.subject_analysis.length }}</p>
                        <p class="text-xs text-gray-500 font-bold mt-1">Subjects</p>
                    </div>
                </div>

                <!-- Tabs: Students | Subject Analysis -->
                <div class="flex gap-1 bg-gray-100 rounded-xl p-1 w-fit">
                    <button @click="activeTab = 'students'" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors" :class="activeTab === 'students' ? 'bg-white text-[#2c5f2d] shadow-sm' : 'text-gray-500 hover:text-gray-700'">Student Results</button>
                    <button @click="activeTab = 'subjects'" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors" :class="activeTab === 'subjects' ? 'bg-white text-[#2c5f2d] shadow-sm' : 'text-gray-500 hover:text-gray-700'">Subject Analysis</button>
                </div>

                <!-- ── Student Results Table ─── -->
                <div v-if="activeTab === 'students'" class="bg-white rounded-xl shadow-sm border overflow-x-auto">
                    <table class="min-w-full text-sm divide-y divide-gray-100">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-3 text-left text-xs font-bold text-gray-500 uppercase">Rank</th>
                                <th class="px-3 py-3 text-left text-xs font-bold text-gray-500 uppercase">Index No</th>
                                <th class="px-3 py-3 text-left text-xs font-bold text-gray-500 uppercase min-w-[120px]">Name</th>
                                <th v-for="subj in subjectColumns" :key="subj" class="px-2 py-3 text-center text-xs font-bold text-gray-500 uppercase">{{ subj.length > 8 ? subj.substring(0,7) + '..' : subj }}</th>
                                <!-- O/L specific -->
                                <th v-if="isOL" class="px-3 py-3 text-center text-xs font-bold text-green-600 uppercase">S6</th>
                                <th v-if="isOL" class="px-3 py-3 text-center text-xs font-bold text-blue-600 uppercase">C3</th>
                                <!-- A/L specific -->
                                <th v-if="isAL" class="px-3 py-3 text-center text-xs font-bold text-amber-600 uppercase">Avg Z</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="student in analysisResults.students" :key="student.index_number" class="hover:bg-gray-50">
                                <td class="px-3 py-2.5 text-xs font-bold text-gray-400">{{ student.rank }}</td>
                                <td class="px-3 py-2.5 text-xs font-mono text-gray-700">{{ student.index_number }}</td>
                                <td class="px-3 py-2.5 text-xs font-bold text-gray-900">{{ student.name || '-' }}</td>
                                <!-- Subject grade badges -->
                                <td v-for="subj in subjectColumns" :key="subj" class="px-2 py-2.5 text-center">
                                    <span v-if="student.subjects[subj]" class="inline-flex items-center justify-center w-7 h-7 rounded-full text-xs font-bold" :class="gradeColors[student.subjects[subj]] || 'bg-gray-100 text-gray-500'">{{ student.subjects[subj] }}</span>
                                    <span v-else class="text-gray-300">-</span>
                                </td>
                                <!-- O/L: S6, C3 badges -->
                                <td v-if="isOL" class="px-3 py-2.5 text-center">
                                    <span class="inline-flex items-center justify-center w-8 h-7 rounded text-xs font-bold" :class="student.qualifies_s6 ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'">{{ student.s6 }}</span>
                                </td>
                                <td v-if="isOL" class="px-3 py-2.5 text-center">
                                    <span class="inline-flex items-center justify-center w-8 h-7 rounded text-xs font-bold" :class="student.qualifies_c3 ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500'">{{ student.c3 }}</span>
                                </td>
                                <!-- A/L: Z-score badges per subject + avg -->
                                <td v-if="isAL" class="px-3 py-2.5 text-center">
                                    <span class="text-xs font-bold" :class="student.avg_z_score >= 0 ? 'text-green-600' : 'text-red-600'">{{ student.avg_z_score }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- ── Subject Analysis ─── -->
                <div v-if="activeTab === 'subjects'" class="space-y-4">
                    <div v-for="sa in analysisResults.subject_analysis" :key="sa.subject" class="bg-white rounded-xl shadow-sm border p-5">
                        <div class="flex items-center justify-between mb-3">
                            <h4 class="font-bold text-gray-800">{{ sa.subject }}</h4>
                            <span class="px-3 py-1 rounded-full text-xs font-bold" :class="sa.pass_rate >= 80 ? 'bg-green-100 text-green-700' : sa.pass_rate >= 50 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'">
                                {{ sa.pass_rate }}% Pass Rate
                            </span>
                        </div>

                        <!-- Stats row -->
                        <div class="grid grid-cols-5 gap-3 mb-3">
                            <div class="text-center"><p class="text-sm font-bold text-green-600">{{ sa.a_count }}</p><p class="text-[10px] text-gray-400">A</p></div>
                            <div class="text-center"><p class="text-sm font-bold text-blue-600">{{ sa.b_count }}</p><p class="text-[10px] text-gray-400">B</p></div>
                            <div class="text-center"><p class="text-sm font-bold text-yellow-600">{{ sa.c_count }}</p><p class="text-[10px] text-gray-400">C</p></div>
                            <div class="text-center"><p class="text-sm font-bold text-orange-600">{{ sa.s_count }}</p><p class="text-[10px] text-gray-400">S</p></div>
                            <div class="text-center"><p class="text-sm font-bold text-red-600">{{ sa.w_count }}</p><p class="text-[10px] text-gray-400">W/F</p></div>
                        </div>

                        <!-- Grade distribution bar -->
                        <div class="flex h-5 rounded-lg overflow-hidden">
                            <div v-if="sa.a_count" class="bg-green-500 flex items-center justify-center text-[10px] font-bold text-white" :style="{ width: (sa.a_count / sa.total * 100) + '%' }">A</div>
                            <div v-if="sa.b_count" class="bg-blue-500 flex items-center justify-center text-[10px] font-bold text-white" :style="{ width: (sa.b_count / sa.total * 100) + '%' }">B</div>
                            <div v-if="sa.c_count" class="bg-yellow-500 flex items-center justify-center text-[10px] font-bold text-white" :style="{ width: (sa.c_count / sa.total * 100) + '%' }">C</div>
                            <div v-if="sa.s_count" class="bg-orange-500 flex items-center justify-center text-[10px] font-bold text-white" :style="{ width: (sa.s_count / sa.total * 100) + '%' }">S</div>
                            <div v-if="sa.w_count" class="bg-red-500 flex items-center justify-center text-[10px] font-bold text-white" :style="{ width: (sa.w_count / sa.total * 100) + '%' }">W</div>
                        </div>

                        <!-- A/L: show mean and std dev -->
                        <div v-if="isAL && analysisResults.subject_stats && analysisResults.subject_stats[sa.subject]" class="mt-2 flex gap-4 text-xs text-gray-500">
                            <span>Mean: <strong class="text-gray-700">{{ analysisResults.subject_stats[sa.subject].mean }}</strong></span>
                            <span>Std Dev: <strong class="text-gray-700">{{ analysisResults.subject_stats[sa.subject].stddev }}</strong></span>
                        </div>
                    </div>
                </div>

                <!-- A/L: Z-Score detail table -->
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
                                <th v-for="subj in subjectColumns" :key="subj" class="px-2 py-2 text-center font-bold text-gray-500">{{ subj.length > 8 ? subj.substring(0,7)+'..' : subj }}</th>
                                <th class="px-3 py-2 text-center font-bold text-amber-600">Avg Z</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="student in analysisResults.students" :key="student.index_number" class="hover:bg-gray-50">
                                <td class="px-3 py-2 font-bold text-gray-700">{{ student.rank }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ student.name || student.index_number }}</td>
                                <td v-for="subj in subjectColumns" :key="subj" class="px-2 py-2 text-center">
                                    <span v-if="student.z_scores[subj] !== null" class="font-bold" :class="student.z_scores[subj] >= 0 ? 'text-green-600' : 'text-red-600'">{{ student.z_scores[subj] }}</span>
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
