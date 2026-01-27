<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ exams: Object, filters: Object, availableYears: Array });
const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin');

const typeLabels = { term: 'Term Exam', ol: 'O/L Exam', al: 'A/L Exam' };
const typeColors = { term: 'bg-blue-100 text-blue-700', ol: 'bg-purple-100 text-purple-700', al: 'bg-amber-100 text-amber-700' };
</script>

<template>
    <Head title="Exams & Results" />
    <AuthenticatedLayout>
        <template #header>Exams & Results</template>

        <div class="py-4 space-y-6">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Examination Management</h2>
                    <p class="text-sm text-gray-500">O/L, A/L and Term exam results with analysis</p>
                </div>
                <Link v-if="isAdmin" :href="route('exams.create')" class="px-4 py-2 bg-[#2c5f2d] text-white rounded-xl text-sm font-bold hover:bg-[#1e4420] transition-colors shadow-lg">
                    + New Exam
                </Link>
            </div>

            <!-- Exam List -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase">Exam Name</th>
                            <th class="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase">Type</th>
                            <th class="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase">Year</th>
                            <th class="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase">Results</th>
                            <th class="px-6 py-3 text-right text-xs font-bold text-gray-500 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="exam in exams?.data" :key="exam.id" class="hover:bg-gray-50 transition-colors">
                            <td class="px-6 py-4">
                                <Link :href="route('exams.show', exam.id)" class="font-bold text-gray-900 hover:text-[#2c5f2d]">{{ exam.name }}</Link>
                            </td>
                            <td class="px-6 py-4">
                                <span class="px-2 py-1 rounded-full text-xs font-bold" :class="typeColors[exam.type]">{{ typeLabels[exam.type] }}</span>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-600">{{ exam.year }}{{ exam.term ? ` - Term ${exam.term}` : '' }}</td>
                            <td class="px-6 py-4 text-sm text-gray-600">{{ exam.results_count || 0 }} entries</td>
                            <td class="px-6 py-4 text-right space-x-2">
                                <Link :href="route('exams.show', exam.id)" class="text-xs font-bold text-[#2c5f2d] hover:underline">View</Link>
                                <Link v-if="isAdmin" :href="route('exams.enter-results', exam.id)" class="text-xs font-bold text-blue-600 hover:underline">Enter Results</Link>
                            </td>
                        </tr>
                        <tr v-if="!exams?.data?.length">
                            <td colspan="5" class="px-6 py-12 text-center text-gray-400 italic">No exams created yet. Click "New Exam" to start.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="exams?.links" class="flex justify-center gap-1">
                <template v-for="link in exams.links" :key="link.label">
                    <Link v-if="link.url" :href="link.url" class="px-3 py-1 text-xs rounded border" :class="link.active ? 'bg-[#2c5f2d] text-white border-[#2c5f2d]' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50'" v-html="link.label" />
                    <span v-else class="px-3 py-1 text-xs text-gray-300" v-html="link.label" />
                </template>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
