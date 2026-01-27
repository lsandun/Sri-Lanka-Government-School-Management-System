<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, Link } from '@inertiajs/vue3';

const form = useForm({
    name: '',
    type: 'term',
    year: new Date().getFullYear(),
    term: 1,
    grade: '',
});

const submit = () => {
    form.post(route('exams.store'));
};
</script>

<template>
    <Head title="Create Exam" />
    <AuthenticatedLayout>
        <template #header>Create New Exam</template>

        <div class="max-w-2xl mx-auto py-6">
            <Link :href="route('exams.index')" class="inline-flex items-center text-sm text-gray-600 hover:text-[#2c5f2d] font-medium mb-6">
                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Back to Exams
            </Link>

            <form @submit.prevent="submit" class="bg-white rounded-xl shadow-sm border border-gray-100 p-8 space-y-6">
                <div>
                    <label class="block text-sm font-bold text-gray-700 mb-1">Exam Name</label>
                    <input v-model="form.name" type="text" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d]" placeholder="e.g. Term 1 Exam 2026 - Grade 10" required />
                    <div v-if="form.errors.name" class="text-red-500 text-xs mt-1">{{ form.errors.name }}</div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-1">Exam Type</label>
                        <select v-model="form.type" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d]">
                            <option value="term">Term Exam</option>
                            <option value="ol">O/L Exam</option>
                            <option value="al">A/L Exam</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-1">Year</label>
                        <input v-model="form.year" type="number" min="2000" max="2100" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d]" />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div v-if="form.type === 'term'">
                        <label class="block text-sm font-bold text-gray-700 mb-1">Term</label>
                        <select v-model="form.term" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d]">
                            <option :value="1">Term 1</option>
                            <option :value="2">Term 2</option>
                            <option :value="3">Term 3</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-1">Grade (optional)</label>
                        <input v-model="form.grade" type="text" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d]" placeholder="e.g. 10 or 11" />
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t">
                    <Link :href="route('exams.index')" class="px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-bold text-gray-700 hover:bg-gray-50">Cancel</Link>
                    <button type="submit" :disabled="form.processing" class="px-6 py-2 bg-[#2c5f2d] text-white rounded-lg text-sm font-bold hover:bg-[#1e4420] disabled:opacity-50">
                        {{ form.processing ? 'Creating...' : 'Create Exam' }}
                    </button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
