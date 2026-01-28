<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
    exam: Object,
    students: Array,
    existingResults: Object,
    subjects: Array,
    filters: Object,
});

const selectedGrade = ref(props.filters?.grade || '');
const selectedClass = ref(props.filters?.class || '');

// Sri Lankan grade options for O/L and A/L
const gradeOptions = ['A', 'B', 'C', 'S', 'W'];

// Check if exam is O/L or A/L (grade-based) or Term (marks-based)
const isGradeBased = computed(() => props.exam?.type === 'ol' || props.exam?.type === 'al');

// Build initial results data from existing
const resultsData = ref({});
props.students?.forEach(student => {
    resultsData.value[student.id] = {};
    props.subjects?.forEach(sub => {
        const existing = (props.existingResults?.[student.id] || []).find(r => r.subject === sub);
        if (isGradeBased.value) {
            // For O/L and A/L, store grade directly
            resultsData.value[student.id][sub] = existing?.grade_result ?? '';
        } else {
            // For term exams, store marks
            resultsData.value[student.id][sub] = existing?.marks ?? '';
        }
    });
});

const form = useForm({ results: [], is_grade_based: false });

const saveResults = () => {
    const results = [];
    for (const studentId in resultsData.value) {
        for (const subject in resultsData.value[studentId]) {
            const value = resultsData.value[studentId][subject];
            if (value !== '' && value !== null) {
                if (isGradeBased.value) {
                    // For O/L and A/L, send grade directly
                    results.push({
                        student_id: parseInt(studentId),
                        subject: subject,
                        grade: value, // A, B, C, S, W
                    });
                } else {
                    // For term exams, send marks
                    results.push({
                        student_id: parseInt(studentId),
                        subject: subject,
                        marks: parseFloat(value),
                    });
                }
            }
        }
    }
    form.results = results;
    form.is_grade_based = isGradeBased.value;
    form.post(route('exams.add-results', props.exam.id));
};

const applyFilter = () => {
    const params = {};
    if (selectedGrade.value) params.grade = selectedGrade.value;
    if (selectedClass.value) params.class = selectedClass.value;
    window.location.href = route('exams.enter-results', { exam: props.exam.id, ...params });
};

// CSV Import functionality
const showImportModal = ref(false);
const importFile = ref(null);
const importPreview = ref([]);
const importError = ref('');
const importing = ref(false);

const handleFileSelect = (event) => {
    const file = event.target.files[0];
    if (!file) return;

    importFile.value = file;
    importError.value = '';

    const reader = new FileReader();
    reader.onload = (e) => {
        try {
            const text = e.target.result;
            const lines = text.split('\n').filter(line => line.trim());
            const headers = lines[0].split(',').map(h => h.trim());

            // Preview first 5 rows
            importPreview.value = lines.slice(1, 6).map(line => {
                const values = line.split(',').map(v => v.trim());
                const row = {};
                headers.forEach((h, i) => {
                    row[h] = values[i] || '';
                });
                return row;
            });
        } catch (err) {
            importError.value = 'Failed to parse CSV file';
        }
    };
    reader.readAsText(file);
};

const importResults = async () => {
    if (!importFile.value) return;

    importing.value = true;
    const formData = new FormData();
    formData.append('file', importFile.value);
    formData.append('exam_id', props.exam.id);
    formData.append('is_grade_based', isGradeBased.value ? '1' : '0');

    try {
        const response = await fetch(route('exams.import-results', props.exam.id), {
            method: 'POST',
            body: formData,
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
        });

        const data = await response.json();

        if (data.success) {
            alert(`Successfully imported ${data.imported} results!`);
            showImportModal.value = false;
            window.location.reload();
        } else {
            importError.value = data.message || 'Import failed';
        }
    } catch (err) {
        importError.value = 'Failed to import results';
    } finally {
        importing.value = false;
    }
};

const getGradeColor = (grade) => {
    const colors = {
        'A': 'bg-green-100 text-green-700 border-green-300',
        'B': 'bg-blue-100 text-blue-700 border-blue-300',
        'C': 'bg-yellow-100 text-yellow-700 border-yellow-300',
        'S': 'bg-orange-100 text-orange-700 border-orange-300',
        'W': 'bg-red-100 text-red-700 border-red-300',
        'F': 'bg-red-100 text-red-700 border-red-300',
    };
    return colors[grade] || 'bg-gray-100 text-gray-700 border-gray-300';
};

const typeLabels = { term: 'Term Exam', ol: 'O/L Exam', al: 'A/L Exam' };
</script>

<template>
    <Head title="Enter Results" />
    <AuthenticatedLayout>
        <template #header>Enter Results</template>

        <div class="py-4 space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <Link :href="route('exams.show', exam.id)" class="inline-flex items-center text-sm text-gray-600 hover:text-[#2c5f2d] font-medium">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                        Back to {{ exam.name }}
                    </Link>
                    <h2 class="text-xl font-bold text-gray-800 mt-2">Enter Results: {{ exam.name }}</h2>
                    <p class="text-sm text-gray-500">
                        {{ typeLabels[exam.type] }}
                        <span v-if="isGradeBased" class="ml-2 px-2 py-0.5 bg-purple-100 text-purple-700 rounded-full text-xs font-bold">
                            Grade-based (A, B, C, S, W)
                        </span>
                        <span v-else class="ml-2 px-2 py-0.5 bg-blue-100 text-blue-700 rounded-full text-xs font-bold">
                            Marks-based (0-100)
                        </span>
                    </p>
                </div>
                <button
                    @click="showImportModal = true"
                    class="px-4 py-2 bg-purple-600 text-white rounded-xl text-sm font-bold hover:bg-purple-700 inline-flex items-center"
                >
                    <svg class="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" /></svg>
                    Import CSV
                </button>
            </div>

            <!-- Filter -->
            <div class="bg-white rounded-xl shadow-sm border p-4 flex items-end gap-4">
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Grade</label>
                    <input v-model="selectedGrade" type="text" class="rounded-lg border-gray-300 text-sm w-24" placeholder="e.g. 10" />
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Class</label>
                    <input v-model="selectedClass" type="text" class="rounded-lg border-gray-300 text-sm w-24" placeholder="e.g. A" />
                </div>
                <button @click="applyFilter" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg text-sm font-bold text-gray-700 transition-colors">Filter</button>
            </div>

            <!-- Grade Legend for O/L and A/L -->
            <div v-if="isGradeBased" class="bg-gradient-to-r from-green-50 to-purple-50 rounded-xl border border-green-100 p-4">
                <p class="text-sm font-bold text-gray-700 mb-2">Sri Lankan Grading System:</p>
                <div class="flex flex-wrap gap-3">
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-green-100 text-green-700 border border-green-300">A - Distinction (75-100)</span>
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-700 border border-blue-300">B - Very Good (65-74)</span>
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-yellow-100 text-yellow-700 border border-yellow-300">C - Credit (55-64)</span>
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-orange-100 text-orange-700 border border-orange-300">S - Ordinary Pass (35-54)</span>
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-red-100 text-red-700 border border-red-300">W - Weak/Fail (Below 35)</span>
                </div>
            </div>

            <!-- Results Entry Table -->
            <div class="bg-white rounded-xl shadow-sm border overflow-x-auto">
                <form @submit.prevent="saveResults">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-bold text-gray-500 uppercase sticky left-0 bg-gray-50 z-10">#</th>
                                <th class="px-4 py-3 text-left text-xs font-bold text-gray-500 uppercase sticky left-8 bg-gray-50 z-10 min-w-[160px]">Student</th>
                                <th v-for="sub in subjects" :key="sub" class="px-3 py-3 text-center text-xs font-bold text-gray-500 uppercase min-w-[80px]">
                                    {{ sub.length > 10 ? sub.substring(0, 8) + '..' : sub }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(student, idx) in students" :key="student.id" class="hover:bg-gray-50">
                                <td class="px-4 py-2 text-xs text-gray-400 sticky left-0 bg-white">{{ idx + 1 }}</td>
                                <td class="px-4 py-2 sticky left-8 bg-white">
                                    <p class="text-sm font-bold text-gray-900">{{ student.full_name }}</p>
                                    <p class="text-xs text-gray-400">{{ student.index_number }}</p>
                                </td>
                                <td v-for="sub in subjects" :key="sub" class="px-2 py-2">
                                    <!-- Grade-based entry for O/L and A/L -->
                                    <select
                                        v-if="isGradeBased"
                                        v-model="resultsData[student.id][sub]"
                                        class="w-full text-center rounded border-gray-300 text-sm py-1.5 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] font-bold"
                                        :class="getGradeColor(resultsData[student.id][sub])"
                                    >
                                        <option value="">-</option>
                                        <option v-for="g in gradeOptions" :key="g" :value="g">{{ g }}</option>
                                    </select>
                                    <!-- Marks-based entry for Term exams -->
                                    <input
                                        v-else
                                        v-model="resultsData[student.id][sub]"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="1"
                                        class="w-full text-center rounded border-gray-300 text-sm py-1 focus:border-[#2c5f2d] focus:ring-[#2c5f2d]"
                                        placeholder="-"
                                    />
                                </td>
                            </tr>
                            <tr v-if="!students?.length">
                                <td :colspan="2 + (subjects?.length || 0)" class="px-4 py-12 text-center text-gray-400 italic">
                                    No students found. Try adjusting the grade/class filter above.
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="p-4 bg-gray-50 border-t flex justify-end">
                        <button type="submit" :disabled="form.processing" class="px-6 py-2.5 bg-[#2c5f2d] text-white rounded-xl text-sm font-bold hover:bg-[#1e4420] disabled:opacity-50 shadow-lg">
                            {{ form.processing ? 'Saving...' : 'Save All Results' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Import CSV Modal -->
        <div v-if="showImportModal" class="fixed inset-0 z-[100] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity backdrop-blur-sm" @click="showImportModal = false"></div>

            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-2xl bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-2xl border border-gray-200">
                    <div class="bg-white px-6 pb-4 pt-5">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-bold text-gray-900">Import Results from CSV</h3>
                            <button @click="showImportModal = false" class="text-gray-400 hover:text-gray-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </button>
                        </div>

                        <!-- Instructions -->
                        <div class="mb-4 p-4 bg-blue-50 rounded-lg border border-blue-100">
                            <p class="text-sm font-bold text-blue-800 mb-2">CSV Format Instructions (Sri Lankan DOE Standard):</p>
                            <p class="text-xs text-blue-700 mb-2">
                                First column: <strong>Index Number</strong> (or Admission No, Reg No), followed by subject columns.
                            </p>
                            <div class="text-xs text-blue-600 font-mono bg-blue-100 p-2 rounded overflow-x-auto">
                                <div v-if="isGradeBased">Index Number,Mathematics,Sinhala,English,Science<br>STU-001,A,B,C,S<br>STU-002,B,A,W,A<br>STU-003,C,S,AB,B</div>
                                <div v-else>Index Number,Mathematics,Sinhala,English,Science<br>STU-001,85,72,68,78<br>STU-002,92,88,75,80</div>
                            </div>
                            <div v-if="isGradeBased" class="mt-2 text-xs text-blue-700">
                                <strong>Supported Grades:</strong> A, B, C, S, W (or F), AB (Absent)
                            </div>
                        </div>

                        <!-- File Upload -->
                        <div class="mb-4">
                            <label class="block text-sm font-bold text-gray-700 mb-2">Select CSV File</label>
                            <input
                                type="file"
                                accept=".csv"
                                @change="handleFileSelect"
                                class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-bold file:bg-purple-100 file:text-purple-700 hover:file:bg-purple-200"
                            />
                        </div>

                        <!-- Error Message -->
                        <div v-if="importError" class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg">
                            <p class="text-sm text-red-700">{{ importError }}</p>
                        </div>

                        <!-- Preview -->
                        <div v-if="importPreview.length" class="mb-4">
                            <p class="text-sm font-bold text-gray-700 mb-2">Preview (first 5 rows):</p>
                            <div class="overflow-x-auto border rounded-lg">
                                <table class="min-w-full text-xs">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th v-for="(_, key) in importPreview[0]" :key="key" class="px-3 py-2 text-left font-bold text-gray-600">{{ key }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        <tr v-for="(row, idx) in importPreview" :key="idx">
                                            <td v-for="(val, key) in row" :key="key" class="px-3 py-2">
                                                <span v-if="isGradeBased && key !== 'Index Number'" class="px-2 py-0.5 rounded text-xs font-bold" :class="getGradeColor(val)">{{ val || '-' }}</span>
                                                <span v-else>{{ val || '-' }}</span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="bg-gray-50 px-6 py-4 flex justify-end gap-3 border-t border-gray-100">
                        <button
                            @click="showImportModal = false"
                            class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
                        >
                            Cancel
                        </button>
                        <button
                            @click="importResults"
                            :disabled="!importFile || importing"
                            class="px-4 py-2 text-sm font-bold text-white bg-purple-600 rounded-lg hover:bg-purple-700 disabled:opacity-50 disabled:cursor-not-allowed flex items-center"
                        >
                            <svg v-if="importing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                            {{ importing ? 'Importing...' : 'Import Results' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
