<script setup>
import { ref, watch, computed } from 'vue';
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from '@headlessui/vue';
import { ExclamationTriangleIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import axios from 'axios';

const props = defineProps({
    show: Boolean,
    grade: Object, // { id, name, classes: [] }
});

const emit = defineEmits(['close', 'cleared']);

const selectedClasses = ref([]);
const loading = ref(false);

const allChecked = computed({
    get: () => props.grade?.classes?.length > 0 && selectedClasses.value.length === props.grade.classes.length,
    set: (val) => {
        if (val) {
            selectedClasses.value = props.grade.classes.map(c => c.id);
        } else {
            selectedClasses.value = [];
        }
    }
});

// Reset when modal opens for a new grade
watch(() => props.grade, (newGrade) => {
    if (newGrade && newGrade.classes) {
        // Default to ALL checked
        selectedClasses.value = newGrade.classes.map(c => c.id);
    } else {
        selectedClasses.value = [];
    }
}, { immediate: true });

const submit = async () => {
    if (selectedClasses.value.length === 0) return;
    if (!confirm(`Are you sure you want to clear timetables for ${selectedClasses.value.length} classes? This cannot be undone.`)) return;

    loading.value = true;
    try {
        await axios.delete(route('timetable.bulk-clear'), {
            data: { class_ids: selectedClasses.value }
        });
        emit('cleared');
        emit('close');
        alert('Timetables cleared successfully.');
    } catch (err) {
        console.error(err);
        alert('Failed to clear timetables.');
    } finally {
        loading.value = false;
    }
};
</script>

<template>
    <TransitionRoot as="template" :show="show">
        <Dialog as="div" class="relative z-50" @close="$emit('close')">
            <TransitionChild as="template" enter="ease-out duration-300" enter-from="opacity-0" enter-to="opacity-100" leave="ease-in duration-200" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" />
            </TransitionChild>

            <div class="fixed inset-0 z-10 overflow-y-auto">
                <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                    <TransitionChild as="template" enter="ease-out duration-300" enter-from="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" enter-to="opacity-100 translate-y-0 sm:scale-100" leave="ease-in duration-200" leave-from="opacity-100 translate-y-0 sm:scale-100" leave-to="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">
                        <DialogPanel class="relative transform overflow-hidden rounded-lg bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg">
                            
                            <!-- Header -->
                            <div class="bg-red-50 px-4 py-3 border-b border-red-100 sm:flex sm:items-start">
                                <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-red-100 sm:mx-0 sm:h-10 sm:w-10">
                                    <ExclamationTriangleIcon class="h-6 w-6 text-red-600" aria-hidden="true" />
                                </div>
                                <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left w-full">
                                    <DialogTitle as="h3" class="text-base font-semibold leading-6 text-red-900">Clear Timetables</DialogTitle>
                                    <div class="mt-2 text-sm text-red-700">
                                        <p>Bulk delete timetable entries for {{ grade?.name }}. This action cannot be undone.</p>
                                    </div>
                                </div>
                                <button @click="$emit('close')" class="text-red-400 hover:text-red-500 ml-auto">
                                    <XMarkIcon class="h-6 w-6" />
                                </button>
                            </div>

                            <!-- Body -->
                            <div class="px-4 py-5 sm:p-6">
                                <div class="mb-4">
                                    <div class="flex items-center justify-between mb-3">
                                        <span class="text-sm font-bold text-gray-700">Select Classes to Clear:</span>
                                        <label class="flex items-center text-sm text-gray-600 cursor-pointer hover:text-gray-900">
                                            <input type="checkbox" v-model="allChecked" class="rounded border-gray-300 text-red-600 focus:ring-red-500 mr-2">
                                            Select All
                                        </label>
                                    </div>

                                    <div class="grid grid-cols-2 gap-3 max-h-60 overflow-y-auto p-1 text-left">
                                        <label v-for="cls in grade?.classes" :key="cls.id" 
                                            class="flex items-center p-3 border rounded-lg cursor-pointer transition-colors"
                                            :class="selectedClasses.includes(cls.id) ? 'bg-red-50 border-red-200' : 'bg-white border-gray-200 hover:border-gray-300'"
                                        >
                                            <input type="checkbox" :value="cls.id" v-model="selectedClasses" class="rounded border-gray-300 text-red-600 focus:ring-red-500 mt-0.5">
                                            <span class="ml-2 text-sm font-bold text-gray-700">{{ cls.name }}</span>
                                        </label>
                                    </div>
                                    <p v-if="selectedClasses.length === 0" class="text-xs text-red-500 mt-2 font-bold text-left">Please select at least one class.</p>
                                </div>
                            </div>

                            <!-- Footer -->
                            <div class="bg-gray-50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6">
                                <button 
                                    type="button" 
                                    class="inline-flex w-full justify-center rounded-md bg-red-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-500 sm:ml-3 sm:w-auto flex items-center disabled:opacity-50" 
                                    @click="submit"
                                    :disabled="loading || selectedClasses.length === 0"
                                >
                                    <svg v-if="loading" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    {{ loading ? 'Clearing...' : 'Clear Selected' }}
                                </button>
                                <button type="button" class="mt-3 inline-flex w-full justify-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 sm:mt-0 sm:w-auto" @click="$emit('close')">Cancel</button>
                            </div>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
