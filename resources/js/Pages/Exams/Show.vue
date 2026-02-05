<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    exam: Object,
    studentResults: Array,
    subjectAnalysis: Array,
    totalStudents: Number,
    olSummary: { type: Object, default: null },
    alSubjectStats: { type: Object, default: null },
});

const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin');
const activeTab = ref('results');

const overallAverage = computed(() => {
    if (!props.studentResults?.length) return 0;
    const sum = props.studentResults.reduce((acc, s) => acc + s.average, 0);
    return (sum / props.studentResults.length).toFixed(1);
});

const typeLabels = { term: 'Term Exam', ol: 'O/L Exam', al: 'A/L Exam' };

const gradeColors = {
    'A': 'bg-green-100 text-green-700',
    'B': 'bg-blue-100 text-blue-700',
    'C': 'bg-yellow-100 text-yellow-700',
    'S': 'bg-orange-100 text-orange-700',
    'W': 'bg-red-100 text-red-700',
    'F': 'bg-red-100 text-red-700',
};

function zScoreClass(z) {
    if (z === null || z === undefined) return 'text-gray-400';
    if (z >= 1) return 'text-green-700 font-bold';
    if (z >= 0) return 'text-green-600';
    if (z >= -1) return 'text-orange-600';
    return 'text-red-600 font-bold';
}

const alSubjects = computed(() => {
    if (!props.alSubjectStats) return [];
    return Object.keys(props.alSubjectStats);
});
</script>

<template>
    <Head :title="exam.name" />
    <AuthenticatedLayout>
        <template #header>Exam Results</template>

        <div class="py-4 space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <Link :href="route('exams.index')" class="inline-flex items-center text-sm text-gray-600 hover:text-[#2c5f2d] font-medium">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                        Back to Exams
                    </Link>
                    <h2 class="text-xl font-bold text-gray-800 mt-2">{{ exam.name }}</h2>
                    <p class="text-sm text-gray-500">{{ typeLabels[exam.type] }} | {{ exam.year }}{{ exam.term ? ` - Term ${exam.term}` : '' }}</p>
                </div>
                <div class="flex gap-3">
                    <a
                        :href="route('exams.pdf', exam.id) + '?include_analysis=1'"
                        target="_blank"
                        class="px-4 py-2 bg-red-600 text-white rounded-xl text-sm font-bold hover:bg-red-700 inline-flex items-center"
                    >
                        <svg class="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                        Export PDF
                    </a>
                    <Link v-if="isAdmin" :href="route('exams.enter-results', exam.id)" class="px-4 py-2 bg-[#2c5f2d] text-white rounded-xl text-sm font-bold hover:bg-[#1e4420]">
                        Enter / Edit Results
                    </Link>
                </div>
            </div>

            <!-- Summary Cards -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-white rounded-xl shadow-sm border p-4 text-center">
                    <p class="text-2xl font-bold text-gray-900">{{ totalStudents }}</p>
                    <p class="text-xs text-gray-500 font-bold">Total Students</p>
                </div>
                <div class="bg-white rounded-xl shadow-sm border p-4 text-center">
                    <p class="text-2xl font-bold text-blue-600">{{ overallAverage }}%</p>
                    <p class="text-xs text-gray-500 font-bold">Average Marks</p>
                </div>
                <div class="bg-white rounded-xl shadow-sm border p-4 text-center">
                    <p class="text-2xl font-bold text-green-600">{{ subjectAnalysis?.length || 0 }}</p>
                    <p class="text-xs text-gray-500 font-bold">Subjects</p>
                </div>
                <div class="bg-white rounded-xl shadow-sm border p-4 text-center">
                    <p class="text-2xl font-bold text-purple-600">{{ exam.grade || 'All' }}</p>
                    <p class="text-xs text-gray-500 font-bold">Grade</p>
                </div>
            </div>

            <!-- O/L S6 / C3 Summary Cards -->
            <div v-if="olSummary" class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-green-50 rounded-xl shadow-sm border border-green-200 p-4 text-center">
                    <p class="text-2xl font-bold text-green-700">{{ olSummary.s6_qualifiers }}</p>
                    <p class="text-xs text-green-600 font-bold">S6 Qualifiers</p>
                    <p class="text-xs text-green-500 mt-1">{{ olSummary.s6_percentage }}% of students</p>
                </div>
                <div class="bg-blue-50 rounded-xl shadow-sm border border-blue-200 p-4 text-center">
                    <p class="text-2xl font-bold text-blue-700">{{ olSummary.c3_qualifiers }}</p>
                    <p class="text-xs text-blue-600 font-bold">C3 Qualifiers</p>
                    <p class="text-xs text-blue-500 mt-1">{{ olSummary.c3_percentage }}% of students</p>
                </div>
                <div class="bg-white rounded-xl shadow-sm border p-4 text-center">
                    <p class="text-2xl font-bold text-gray-900">{{ olSummary.total_students - olSummary.s6_qualifiers }}</p>
                    <p class="text-xs text-gray-500 font-bold">Did not qualify S6</p>
                </div>
                <div class="bg-white rounded-xl shadow-sm border p-4 text-center">
                    <p class="text-2xl font-bold text-gray-900">{{ olSummary.total_students - olSummary.c3_qualifiers }}</p>
                    <p class="text-xs text-gray-500 font-bold">Did not qualify C3</p>
                </div>
            </div>

            <!-- Tabs -->
            <div class="flex gap-1 bg-gray-100 rounded-xl p-1 w-fit">
                <button @click="activeTab = 'results'" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors" :class="activeTab === 'results' ? 'bg-white text-[#2c5f2d] shadow-sm' : 'text-gray-500 hover:text-gray-700'">Student Results</button>
                <button @click="activeTab = 'analysis'" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors" :class="activeTab === 'analysis' ? 'bg-white text-[#2c5f2d] shadow-sm' : 'text-gray-500 hover:text-gray-700'">Subject Analysis</button>
                <button v-if="alSubjectStats" @click="activeTab = 'zscores'" class="px-4 py-2 rounded-lg text-sm font-bold transition-colors" :class="activeTab === 'zscores' ? 'bg-white text-[#2c5f2d] shadow-sm' : 'text-gray-500 hover:text-gray-700'">A/L Z-Scores</button>
            </div>

            <!-- Student Results Tab -->
            <div v-if="activeTab === 'results'" class="bg-white rounded-xl shadow-sm border overflow-hidden">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-bold text-gray-500 uppercase">Rank</th>
                            <th class="px-4 py-3 text-left text-xs font-bold text-gray-500 uppercase">Student</th>
                            <th class="px-4 py-3 text-left text-xs font-bold text-gray-500 uppercase">Subjects</th>
                            <th v-if="olSummary" class="px-4 py-3 text-center text-xs font-bold text-green-600 uppercase">S6</th>
                            <th v-if="olSummary" class="px-4 py-3 text-center text-xs font-bold text-blue-600 uppercase">C3</th>
                            <th v-if="alSubjectStats" class="px-4 py-3 text-center text-xs font-bold text-purple-600 uppercase">Avg Z</th>
                            <th class="px-4 py-3 text-center text-xs font-bold text-gray-500 uppercase">Total</th>
                            <th class="px-4 py-3 text-center text-xs font-bold text-gray-500 uppercase">Average</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="(sr, idx) in studentResults" :key="sr.student?.id" class="hover:bg-gray-50">
                            <td class="px-4 py-3 text-sm font-bold text-gray-400">{{ idx + 1 }}</td>
                            <td class="px-4 py-3">
                                <Link v-if="sr.student" :href="route('students.show', sr.student.id)" class="font-bold text-gray-900 hover:text-[#2c5f2d]">{{ sr.student.full_name }}</Link>
                                <p class="text-xs text-gray-400">{{ sr.student?.index_number }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    <span v-for="sub in sr.subjects" :key="sub.subject" class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs border" :class="gradeColors[sub.grade] || 'bg-gray-100 text-gray-600'">
                                        <span class="font-medium">{{ sub.subject?.substring(0, 3) }}</span>
                                        <span class="font-bold">{{ sub.marks }}</span>
                                    </span>
                                </div>
                            </td>
                            <!-- O/L S6 / C3 cells -->
                            <td v-if="olSummary" class="px-4 py-3 text-center">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold" :class="sr.qualifies_s6 ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'">
                                    {{ sr.s6 }}<span v-if="sr.qualifies_s6" class="ml-1">&#10003;</span>
                                </span>
                            </td>
                            <td v-if="olSummary" class="px-4 py-3 text-center">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold" :class="sr.qualifies_c3 ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500'">
                                    {{ sr.c3 }}<span v-if="sr.qualifies_c3" class="ml-1">&#10003;</span>
                                </span>
                            </td>
                            <!-- A/L Avg Z-Score cell -->
                            <td v-if="alSubjectStats" class="px-4 py-3 text-center">
                                <span :class="zScoreClass(sr.avg_z_score)" class="text-sm">{{ sr.avg_z_score?.toFixed(2) ?? '—' }}</span>
                            </td>
                            <td class="px-4 py-3 text-center font-bold text-gray-900">{{ sr.total }}</td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-1 rounded-full text-xs font-bold" :class="sr.average >= 65 ? 'bg-green-100 text-green-700' : sr.average >= 35 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'">
                                    {{ sr.average }}%
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!studentResults?.length">
                            <td :colspan="5 + (olSummary ? 2 : 0) + (alSubjectStats ? 1 : 0)" class="px-4 py-12 text-center text-gray-400 italic">No results entered yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Subject Analysis Tab -->
            <div v-if="activeTab === 'analysis'" class="space-y-4">
                <div v-for="sa in subjectAnalysis" :key="sa.subject" class="bg-white rounded-xl shadow-sm border p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="font-bold text-gray-800">{{ sa.subject }}</h3>
                        <span class="px-3 py-1 rounded-full text-xs font-bold" :class="sa.pass_rate >= 80 ? 'bg-green-100 text-green-700' : sa.pass_rate >= 50 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'">
                            {{ sa.pass_rate }}% Pass Rate
                        </span>
                    </div>
                    <div class="grid grid-cols-4 gap-4 mb-4">
                        <div class="text-center"><p class="text-lg font-bold text-gray-900">{{ sa.average }}%</p><p class="text-xs text-gray-400">Average</p></div>
                        <div class="text-center"><p class="text-lg font-bold text-green-600">{{ sa.highest }}</p><p class="text-xs text-gray-400">Highest</p></div>
                        <div class="text-center"><p class="text-lg font-bold text-red-600">{{ sa.lowest }}</p><p class="text-xs text-gray-400">Lowest</p></div>
                        <div class="text-center"><p class="text-lg font-bold text-blue-600">{{ sa.count }}</p><p class="text-xs text-gray-400">Students</p></div>
                    </div>
                    <!-- Grade Distribution Bar -->
                    <div class="flex gap-1 h-8 rounded-lg overflow-hidden">
                        <div v-for="(count, grade) in sa.grade_distribution" :key="grade"
                            class="flex items-center justify-center text-xs font-bold text-white transition-all"
                            :class="{
                                'bg-green-500': grade === 'A',
                                'bg-blue-500': grade === 'B',
                                'bg-yellow-500': grade === 'C',
                                'bg-orange-500': grade === 'S',
                                'bg-red-500': grade === 'W' || grade === 'F',
                            }"
                            :style="{ width: (count / sa.count * 100) + '%', minWidth: '30px' }"
                        >
                            {{ grade }}: {{ count }}
                        </div>
                    </div>
                </div>
                <p v-if="!subjectAnalysis?.length" class="text-center text-gray-400 italic py-8">No analysis data available.</p>
            </div>

            <!-- A/L Z-Score Breakdown Tab -->
            <div v-if="activeTab === 'zscores' && alSubjectStats" class="space-y-4">
                <!-- Subject Stats Summary -->
                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3">
                    <div v-for="(stats, subject) in alSubjectStats" :key="subject" class="bg-white rounded-xl shadow-sm border p-4">
                        <p class="font-bold text-gray-800 text-sm truncate">{{ subject }}</p>
                        <div class="flex justify-between mt-2 text-xs text-gray-500">
                            <span>Mean: <span class="font-bold text-gray-700">{{ stats.mean }}</span></span>
                            <span>SD: <span class="font-bold text-gray-700">{{ stats.stddev }}</span></span>
                        </div>
                    </div>
                </div>

                <!-- Z-Score Table -->
                <div class="bg-white rounded-xl shadow-sm border overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-bold text-gray-500 uppercase sticky left-0 bg-gray-50">Rank</th>
                                <th class="px-4 py-3 text-left text-xs font-bold text-gray-500 uppercase sticky left-12 bg-gray-50">Student</th>
                                <th v-for="subject in alSubjects" :key="subject" class="px-4 py-3 text-center text-xs font-bold text-purple-600 uppercase whitespace-nowrap">{{ subject }}</th>
                                <th class="px-4 py-3 text-center text-xs font-bold text-gray-800 uppercase">Avg Z</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="sr in studentResults" :key="sr.student?.id" class="hover:bg-purple-50">
                                <td class="px-4 py-3 text-sm font-bold text-gray-400 sticky left-0 bg-white">{{ sr.rank }}</td>
                                <td class="px-4 py-3 sticky left-12 bg-white">
                                    <p class="font-bold text-gray-900 text-sm">{{ sr.student?.full_name }}</p>
                                    <p class="text-xs text-gray-400">{{ sr.student?.index_number }}</p>
                                </td>
                                <td v-for="subject in alSubjects" :key="subject" class="px-4 py-3 text-center">
                                    <span :class="zScoreClass(sr.subjects?.find(s => s.subject === subject)?.z_score)" class="text-sm">
                                        {{ sr.subjects?.find(s => s.subject === subject)?.z_score?.toFixed(2) ?? '—' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span :class="zScoreClass(sr.avg_z_score)" class="text-sm font-bold">{{ sr.avg_z_score?.toFixed(2) ?? '—' }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Legend -->
                <div class="flex flex-wrap gap-4 text-xs text-gray-600 bg-gray-50 rounded-xl p-3">
                    <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded-sm bg-green-600"></span> Z &ge; 1 (Excellent)</span>
                    <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded-sm bg-green-400"></span> 0 &le; Z &lt; 1 (Above avg)</span>
                    <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded-sm bg-orange-500"></span> -1 &le; Z &lt; 0 (Below avg)</span>
                    <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded-sm bg-red-600"></span> Z &lt; -1 (Needs attention)</span>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
