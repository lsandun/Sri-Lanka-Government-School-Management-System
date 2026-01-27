<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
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

// Build initial results data from existing
const resultsData = ref({});
props.students?.forEach(student => {
    resultsData.value[student.id] = {};
    props.subjects?.forEach(sub => {
        const existing = (props.existingResults?.[student.id] || []).find(r => r.subject === sub);
        resultsData.value[student.id][sub] = existing?.marks ?? '';
    });
});

const form = useForm({ results: [] });

const saveResults = () => {
    const results = [];
    for (const studentId in resultsData.value) {
        for (const subject in resultsData.value[studentId]) {
            const marks = resultsData.value[studentId][subject];
            if (marks !== '' && marks !== null) {
                results.push({
                    student_id: parseInt(studentId),
                    subject: subject,
                    marks: parseFloat(marks),
                });
            }
        }
    }
    form.results = results;
    form.post(route('exams.add-results', props.exam.id));
};

const applyFilter = () => {
    const params = {};
    if (selectedGrade.value) params.grade = selectedGrade.value;
    if (selectedClass.value) params.class = selectedClass.value;
    window.location.href = route('exams.enter-results', { exam: props.exam.id, ...params });
};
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
                </div>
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
                                    <input
                                        v-model="resultsData[student.id][sub]"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.5"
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
    </AuthenticatedLayout>
</template>
