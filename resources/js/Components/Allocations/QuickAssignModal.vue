<script setup>
import { ref, onMounted, computed } from 'vue';
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from '@headlessui/vue';
import { XMarkIcon, UserIcon, CheckCircleIcon } from '@heroicons/vue/24/outline';
import axios from 'axios';

const props = defineProps({
    show: Boolean,
    classId: [Number, String],
    className: String,
    subjectId: [Number, String],
    subjectName: String,
    currentTeacher: Object,
});

const emit = defineEmits(['close', 'assigned']);

const loading = ref(true);
const suggestions = ref([]);
const allTeachers = ref([]);
const selectedTeacherId = ref('');
const assigning = ref(false);

const fetchData = async () => {
    loading.value = true;
    try {
        const [suggestionsRes, allRes] = await Promise.all([
            axios.get(route('allocations.suggest-teachers'), { params: { subject_id: props.subjectId } }),
            axios.get(route('allocations.teachers-for-subject'), { params: { subject_id: props.subjectId } })
        ]);
        suggestions.value = suggestionsRes.data.data;
        allTeachers.value = allRes.data.data;
        
        if (props.currentTeacher) {
            selectedTeacherId.value = props.currentTeacher.id;
        }
    } catch (e) {
        console.error("Failed to load teachers", e);
    } finally {
        loading.value = false;
    }
};

onMounted(() => {
    if (props.show) {
        fetchData();
    }
});

// Re-fetch when show becomes true
import { watch } from 'vue';
watch(() => props.show, (newVal) => {
    if (newVal) fetchData();
});

const assign = async (teacherId) => {
    assigning.value = true;
    try {
        await axios.post(route('allocations.assign'), {
            class_id: props.classId,
            subject_id: props.subjectId,
            teacher_id: teacherId
        });
        emit('assigned', { classId: props.classId, subjectId: props.subjectId, teacherId });
        emit('close');
    } catch (e) {
        console.error("Assignment failed", e);
        alert("Failed to assign teacher.");
    } finally {
        assigning.value = false;
    }
};

const otherTeachers = computed(() => {
    const suggestedIds = new Set(suggestions.value.map(t => t.id));
    return allTeachers.value.filter(t => !suggestedIds.has(t.id));
});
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
                            <div class="bg-gray-50 px-4 py-3 border-b border-gray-100 flex justify-between items-center">
                                <div>
                                    <h3 class="text-lg font-semibold text-gray-900">Assign Teacher</h3>
                                    <p class="text-sm text-gray-500">{{ subjectName }} for Class {{ className }}</p>
                                </div>
                                <button @click="$emit('close')" class="text-gray-400 hover:text-gray-500">
                                    <XMarkIcon class="h-6 w-6" />
                                </button>
                            </div>

                            <div class="px-4 py-5 sm:p-6">
                                <div v-if="loading" class="text-center py-8 text-gray-500">
                                    Loading suggestions...
                                </div>
                                
                                <div v-else class="space-y-6">
                                    
                                    <!-- Recommended Section -->
                                    <div>
                                        <h4 class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-3">Recommended</h4>
                                        <div class="grid grid-cols-1 gap-2">
                                            <div v-for="teacher in suggestions" :key="teacher.id" 
                                                @click="assign(teacher.id)"
                                                class="cursor-pointer group relative flex items-center justify-between space-x-3 rounded-lg border border-gray-300 bg-white px-4 py-3 shadow-sm hover:border-green-500 hover:ring-1 hover:ring-green-500 focus-within:ring-2 focus-within:ring-green-500 transition-all"
                                                :class="{'bg-green-50 border-green-200': currentTeacher?.id === teacher.id}"
                                            >
                                                <div class="flex min-w-0 flex-1 justify-between space-x-4">
                                                    <div>
                                                        <span class="block text-sm font-medium text-gray-900">{{ teacher.name }}</span>
                                                        <span class="block truncate text-xs text-gray-500">Workload: {{ teacher.workload }} periods</span>
                                                    </div>
                                                </div>
                                                <div v-if="currentTeacher?.id === teacher.id" class="text-green-600">
                                                    <CheckCircleIcon class="h-5 w-5" />
                                                </div>
                                                <div v-else class="text-gray-300 group-hover:text-green-500">
                                                    <span v-if="assigning && selectedTeacherId === teacher.id">...</span>
                                                    <span v-else>Assign</span>
                                                </div>
                                            </div>
                                            <div v-if="suggestions.length === 0" class="text-sm text-gray-500 italic">No direct recommendations found.</div>
                                        </div>
                                    </div>

                                    <!-- Other Teachers Dropdown -->
                                    <div>
                                        <h4 class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-2">Other Qualified Teachers</h4>
                                        <select 
                                            v-model="selectedTeacherId" 
                                            @change="assign(selectedTeacherId)"
                                            class="mt-1 block w-full rounded-md border-gray-300 py-2 pl-3 pr-10 text-base focus:border-green-500 focus:outline-none focus:ring-green-500 sm:text-sm"
                                        >
                                            <option value="" disabled>Select a teacher</option>
                                            <option v-for="teacher in otherTeachers" :key="teacher.id" :value="teacher.id">
                                                {{ teacher.full_name }}
                                            </option>
                                        </select>
                                    </div>

                                </div>
                            </div>

                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
