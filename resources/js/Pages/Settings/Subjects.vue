<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
    subjects: Array,
});

const form = useForm({
    name: '',
});

const editForm = useForm({
    id: null,
    name: '',
    code: '',
});

const search = ref('');
const editingSubject = ref(null);

const filteredSubjects = computed(() => {
    if (!search.value) return props.subjects;
    return props.subjects.filter(s => 
        s.name.toLowerCase().includes(search.value.toLowerCase()) || 
        (s.code && s.code.toLowerCase().includes(search.value.toLowerCase()))
    );
});

const submit = () => {
    form.post(route('subjects.store'), {
        onSuccess: () => form.reset('name'),
        preserveScroll: true,
    });
};

const deleteSubject = (id, name) => {
    if (confirm(`Are you sure you want to delete "${name}"? This action cannot be undone.`)) {
        router.delete(route('subjects.destroy', id), {
            preserveScroll: true,
        });
    }
};

const openEditModal = (subject) => {
    editingSubject.value = subject;
    editForm.id = subject.id;
    editForm.name = subject.name;
    editForm.code = subject.code;
};

const closeEditModal = () => {
    editingSubject.value = null;
    editForm.reset();
    editForm.clearErrors();
};

const updateSubject = () => {
    editForm.put(route('subjects.update', editForm.id), {
        onSuccess: () => closeEditModal(),
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Manage Subjects" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-xl text-gray-800 leading-tight">Manage Subjects</h2>
                    <p class="text-xs text-gray-500 mt-1">Add, edit, or remove subjects.</p>
                </div>
                <Link :href="route('settings.edit')" class="text-sm text-gray-600 hover:text-gray-900 px-3 py-1 bg-gray-100 rounded-lg">
                    &larr; Back to Settings
                </Link>
            </div>
        </template>

        <div class="py-12 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Add New Subject Form -->
                <div class="lg:col-span-1">
                    <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6 border-t-4 border-[#2c5f2d]">
                        <h3 class="text-lg font-bold text-gray-800 mb-4">Add New Subject</h3>
                        <p class="text-sm text-gray-500 mb-6">Manually add a subject if it's missing. This will be marked as "Custom" and can be deleted later.</p>
                        
                        <form @submit.prevent="submit">
                            <div class="mb-4">
                                <label for="name" class="block text-sm font-medium text-gray-700 mb-1">Subject Name</label>
                                <input v-model="form.name" type="text" id="name" class="w-full border-gray-300 rounded-md shadow-sm focus:border-[#2c5f2d] focus:ring focus:ring-[#2c5f2d] focus:ring-opacity-50" placeholder="e.g. Robotics" required>
                                <p v-if="form.errors.name" class="text-red-500 text-xs mt-1">{{ form.errors.name }}</p>
                            </div>
                            
                            <button type="submit" :disabled="form.processing" class="w-full bg-[#2c5f2d] text-white font-bold py-2 px-4 rounded hover:bg-[#1e4420] transition-colors disabled:opacity-50">
                                {{ form.processing ? 'Adding...' : 'Add Subject' }}
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Subject List -->
                <div class="lg:col-span-2">
                    <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                        <div class="flex flex-col sm:flex-row justify-between items-center mb-6 gap-4">
                            <h3 class="text-lg font-bold text-gray-800">All Subjects ({{ filteredSubjects.length }})</h3>
                            <input v-model="search" type="text" placeholder="Search subjects..." class="border-gray-300 rounded-md shadow-sm focus:border-[#2c5f2d] focus:ring focus:ring-[#2c5f2d] focus:ring-opacity-50 text-sm">
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Code</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                        <th scope="col" class="relative px-6 py-3">
                                            <span class="sr-only">Actions</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <tr v-for="subject in filteredSubjects" :key="subject.id" class="hover:bg-gray-50">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center">
                                                <div class="flex-shrink-0 h-8 w-8 rounded-full flex items-center justify-center text-xs font-bold text-white shadow-sm" :style="{ backgroundColor: subject.color }">
                                                    {{ subject.name.charAt(0) }}
                                                </div>
                                                <div class="ml-4">
                                                    <div class="text-sm font-medium text-gray-900">{{ subject.name }}</div>
                                                    <div class="text-xs text-gray-500">{{ subject.category }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            {{ subject.code || '-' }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span v-if="subject.is_custom" class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-yellow-100 text-yellow-800">
                                                Custom
                                            </span>
                                            <span v-else class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-100 text-blue-800">
                                                System
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium space-x-2">
                                            <button 
                                                @click="openEditModal(subject)" 
                                                class="text-indigo-600 hover:text-indigo-900 bg-indigo-50 hover:bg-indigo-100 px-3 py-1 rounded transition-colors"
                                            >
                                                Edit
                                            </button>
                                            <button 
                                                v-if="subject.is_custom" 
                                                @click="deleteSubject(subject.id, subject.name)" 
                                                class="text-red-600 hover:text-red-900 bg-red-50 hover:bg-red-100 px-3 py-1 rounded transition-colors"
                                            >
                                                Delete
                                            </button>
                                        </td>
                                    </tr>
                                    <tr v-if="filteredSubjects.length === 0">
                                        <td colspan="4" class="px-6 py-4 text-center text-sm text-gray-500">
                                            No subjects found.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Edit Modal -->
        <Teleport to="body">
            <div v-if="editingSubject" class="fixed inset-0 z-[9999] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
                <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                    <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" @click="closeEditModal"></div>

                    <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

                    <div class="relative inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg w-full">
                        <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                            <div class="sm:flex sm:items-start">
                                <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-indigo-100 sm:mx-0 sm:h-10 sm:w-10">
                                    <svg class="h-6 w-6 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                </div>
                                <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left w-full">
                                    <h3 class="text-lg leading-6 font-medium text-gray-900" id="modal-title">
                                        Edit Subject
                                    </h3>
                                    <div class="mt-2 text-sm text-gray-500">
                                        Make changes to the subject details.
                                    </div>
                                    <div class="mt-4 space-y-4">
                                         <div>
                                            <label class="block text-sm font-medium text-gray-700">Name</label>
                                            <input v-model="editForm.name" type="text" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                                            <p v-if="editForm.errors.name" class="text-red-500 text-xs mt-1">{{ editForm.errors.name }}</p>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700">Code</label>
                                            <input v-model="editForm.code" type="text" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                                            <p v-if="editForm.errors.code" class="text-red-500 text-xs mt-1">{{ editForm.errors.code }}</p>
                                        </div>
                                        <div v-if="!editingSubject.is_custom" class="bg-yellow-50 p-2 rounded text-xs text-yellow-700 border border-yellow-200">
                                            Note: This is a system subject. Renaming it might affect consistency if used elsewhere, but is allowed.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                            <button @click="updateSubject" type="button" :disabled="editForm.processing" class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-indigo-600 text-base font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:ml-3 sm:w-auto sm:text-sm disabled:opacity-50">
                                {{ editForm.processing ? 'Saving...' : 'Save Changes' }}
                            </button>
                            <button @click="closeEditModal" type="button" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                                Cancel
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </AuthenticatedLayout>
</template>
