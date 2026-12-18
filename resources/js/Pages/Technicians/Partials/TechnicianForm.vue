<script setup>
import { ref, reactive, computed, watch } from 'vue';
import { 
    User, 
    MapLocation, 
    Document, 
    UploadFilled,
    Tools,
    Setting
} from '@element-plus/icons-vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import axios from 'axios';
import BankAccountsTab from './BankAccountsTab.vue';
import PayrollProfileFields from '@/Components/Payroll/PayrollProfileFields.vue';
import PhotoUploader from '@/Components/Forms/PhotoUploader.vue';

const props = defineProps({
    form: {
        type: Object,
        required: true
    },
    photoPreview: {
        type: String,
        default: null
    },
    isEdit: {
        type: Boolean,
        default: false
    },
    technician: {
        type: Object,
        default: null
    },
    availableSpecialties: {
        type: Array,
        default: () => []
    },
    roles: {
        type: Array,
        default: () => []
    },
    shifts: {
        type: Array,
        default: () => []
    }
});

defineEmits(['photo-change', 'photo-remove', 'tax-file-change', 'tax-file-remove']);

// External technicians are providers, not company staff: when the "Interno"
// switch turns off, the whole payroll and attendance state is cleared (the
// "Nómina y asistencia" section is hidden for them).
watch(() => props.form.is_internal, (isInternal) => {
    if (! isInternal) {
        props.form.roles = [];
        props.form.password = '';
        props.form.is_payroll_subject = false;
        props.form.is_attendance_subject = false;
        props.form.can_remote_attendance = false;
        props.form.shift_id = null;
    }
});

// --- SPECIALTY MANAGEMENT ---
const showSpecialtyModal = ref(false);
const editingSpecialty = ref(null);
const savingSpecialty = ref(false);
const loadingSpecialties = ref(false);
const specialtyForm = reactive({
    name: '',
});
const specialtyFormRef = ref(null);

const specialtyRules = reactive({
    name: [{ required: true, message: 'El nombre es requerido', trigger: 'blur' }],
});

// Plain strings shown as options in the select (instant reactivity, no page reload)
const localSpecialties = ref([...props.availableSpecialties]);

// Objects {id, name} shown in the management modal list
const specialtyItems = ref([]);

const sortedSpecialties = computed(() => {
    return [...localSpecialties.value].sort((a, b) => String(a).localeCompare(String(b)));
});

const openSpecialtyModal = async (specialty = null) => {
    editingSpecialty.value = specialty;
    specialtyForm.name = specialty ? specialty.name : '';
    if (specialtyFormRef.value) specialtyFormRef.value.clearValidate();
    showSpecialtyModal.value = true;

    // Fetch the full catalog (with ids) from the database so the list is fresh
    loadingSpecialties.value = true;
    try {
        const { data } = await axios.get(route('technician-specialties.index'));
        specialtyItems.value = Array.isArray(data) ? data : (data?.specialties || []);
    } catch (err) {
        ElMessage.error(err.response?.data?.message || 'Error al cargar las especialidades.');
    } finally {
        loadingSpecialties.value = false;
    }
};

const saveSpecialty = async () => {
    if (!specialtyFormRef.value) return;
    try {
        await specialtyFormRef.value.validate();
    } catch {
        return;
    }

    savingSpecialty.value = true;

    try {
        if (editingSpecialty.value) {
            const { data } = await axios.put(route('technician-specialties.update', { technicianSpecialty: editingSpecialty.value.id }), { name: specialtyForm.name });
            const updated = data.specialty;
            // Update the select options instantly
            const idx = localSpecialties.value.findIndex(s => String(s) === String(editingSpecialty.value.name));
            if (idx !== -1) localSpecialties.value[idx] = updated.name;
            // Update the modal list
            const itemIdx = specialtyItems.value.findIndex(s => s.id === updated.id);
            if (itemIdx !== -1) specialtyItems.value[itemIdx] = updated;
            // Keep the selected values in sync if the edited specialty was selected
            const formIdx = props.form.specialties.findIndex(s => String(s) === String(editingSpecialty.value.name));
            if (formIdx !== -1) props.form.specialties[formIdx] = updated.name;
            ElMessage.success('Especialidad actualizada.');
        } else {
            const { data } = await axios.post(route('technician-specialties.store'), { name: specialtyForm.name });
            localSpecialties.value = [...localSpecialties.value, data.specialty.name];
            specialtyItems.value = [...specialtyItems.value, { ...data.specialty, is_active: true }];
            ElMessage.success('Especialidad creada.');
        }
        showSpecialtyModal.value = false;
    } catch (err) {
        ElMessage.error(err.response?.data?.message || 'Error al guardar la especialidad.');
    } finally {
        savingSpecialty.value = false;
    }
};

const deleteSpecialty = (specialty) => {
    ElMessageBox.confirm(
        `¿Estás seguro de eliminar "${specialty.name}"?`,
        'Eliminar especialidad',
        { confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', type: 'warning' }
    ).then(async () => {
        try {
            await axios.delete(route('technician-specialties.destroy', { technicianSpecialty: specialty.id }));
            // Remove from the select options instantly
            localSpecialties.value = localSpecialties.value.filter(s => String(s) !== String(specialty.name));
            // Remove from the modal list
            specialtyItems.value = specialtyItems.value.filter(s => s.id !== specialty.id);
            ElMessage.success('Especialidad eliminada.');
        } catch (err) {
            ElMessage.error(err.response?.data?.message || 'Error al eliminar la especialidad.');
        }
    }).catch(() => {});
};

const mexicoStates = [
    'Aguascalientes', 'Baja California', 'Baja California Sur', 'Campeche', 'Chiapas', 'Chihuahua',
    'Ciudad de México', 'Coahuila', 'Colima', 'Durango', 'Estado de México', 'Guanajuato',
    'Guerrero', 'Hidalgo', 'Jalisco', 'Michoacán', 'Morelos', 'Nayarit', 'Nuevo León',
    'Oaxaca', 'Puebla', 'Querétaro', 'Quintana Roo', 'San Luis Potosí', 'Sinaloa', 'Sonora',
    'Tabasco', 'Tamaulipas', 'Tlaxcala', 'Veracruz', 'Yucatán', 'Zacatecas'
];
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        <!-- COLUMNA IZQUIERDA: Perfil y Operación -->
        <div class="lg:col-span-2 space-y-6">
            
            <!-- 1. Datos Generales -->
            <div class="bg-white dark:bg-[#1e1e20] shadow-sm rounded-lg border border-gray-100 dark:border-[#2b2b2e] p-6">
                <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2 border-b pb-2 border-gray-100 dark:border-gray-700">
                    <el-icon class="text-primary"><User /></el-icon> Perfil del técnico
                </h3>
                
                <div class="flex flex-col sm:flex-row gap-6 mb-6 items-center sm:items-start">
                    <!-- Foto de Perfil -->
                    <PhotoUploader
                        :preview="photoPreview"
                        @change="(file) => $emit('photo-change', file)"
                        @remove="$emit('photo-remove')"
                    />

                    <div class="flex-1 w-full grid grid-cols-1 md:grid-cols-2 gap-4">
                        <el-form-item label="Nombre completo" prop="name" class="md:col-span-2">
                            <el-input v-model="form.name" placeholder="Ej. Juan Pérez López" />
                        </el-form-item>

                        <el-form-item :label="form.is_internal ? 'Correo electrónico' : 'Correo electrónico (opcional)'" prop="email">
                            <el-input v-model="form.email" placeholder="contacto@tecnico.com" />
                        </el-form-item>

                        <el-form-item
                            v-if="form.is_internal"
                            :label="isEdit && technician?.is_internal ? 'Contraseña (opcional)' : 'Contraseña de acceso'"
                            prop="password"
                        >
                            <el-input
                                v-model="form.password"
                                type="password"
                                show-password
                                autocomplete="new-password"
                                placeholder="Mínimo 8 caracteres"
                            />
                        </el-form-item>

                        <el-form-item v-if="form.is_internal" label="Rol de usuario" prop="roles">
                            <el-select
                                v-model="form.roles"
                                multiple
                                placeholder="Seleccionar roles"
                                class="w-full"
                                collapse-tags
                                collapse-tags-tooltip
                            >
                                <el-option
                                    v-for="role in roles"
                                    :key="role.id"
                                    :label="role.name"
                                    :value="role.name"
                                />
                            </el-select>
                        </el-form-item>

                        <el-form-item label="Teléfono principal (móvil)" prop="phone">
                            <el-input v-model="form.phone" placeholder="10 dígitos" />
                        </el-form-item>

                        <el-form-item label="Tipo de colaborador" class="md:col-span-2">
                            <div class="flex items-center h-10">
                                <el-switch
                                    v-model="form.is_internal"
                                    active-text="Empleado interno"
                                    inactive-text="Proveedor externo"
                                    style="--el-switch-on-color: #f26c17;"
                                />
                            </div>
                            <div class="mt-2 text-xs text-gray-500 bg-gray-50 dark:bg-[#252529] p-3 rounded border border-gray-100 dark:border-[#3f3f46]">
                                <p><span class="font-bold text-gray-700 dark:text-gray-300">Empleado interno:</span> Personal que se encuentra directamente en la nómina de la empresa.</p>
                                <p class="mt-1"><span class="font-bold text-gray-700 dark:text-gray-300">Proveedor externo:</span> Contratista independiente o freelance (pago por destajo/proyecto).</p>
                            </div>
                        </el-form-item>

                        <el-form-item label="Empresa del colaborador" class="md:col-span-2">
                            <div class="flex items-center h-10">
                                <el-switch
                                    v-model="form.is_cmi"
                                    active-text="Colaborador CMI"
                                    inactive-text="Colaborador Construmax"
                                    style="--el-switch-on-color: #7e22ce;"
                                />
                            </div>
                            <div class="mt-2 text-xs text-gray-500 bg-gray-50 dark:bg-[#252529] p-3 rounded border border-gray-100 dark:border-[#3f3f46]">
                                Actívalo cuando el colaborador pertenezca a la empresa CMI, para identificarlo con la etiqueta morada en los listados y en la nómina.
                            </div>
                        </el-form-item>

                        <el-form-item label="Teléfono secundario (emergencias)" prop="secondary_phone">
                            <el-input v-model="form.secondary_phone" placeholder="Opcional" />
                        </el-form-item>

                        <el-form-item label="Nivel / categoría" prop="level">
                            <el-select v-model="form.level" class="w-full">
                                <el-option label="Encargado" value="Encargado" />
                                <el-option label="Auxiliar / Ayudante" value="Auxiliar/Ayudante" />
                            </el-select>
                        </el-form-item>

                        <!-- En creación, el rating va aquí. En edición va en el panel de estatus -->
                        <el-form-item v-if="!isEdit" label="Calificación inicial" prop="rating_avg">
                            <el-rate v-model="form.rating_avg" allow-half />
                            <p class="text-xs text-gray-400 mt-1">Sugerido dejar en 0 para ingresos recientes.</p>
                        </el-form-item>
                    </div>
                </div>
            </div>

            <!-- 2. Geolocalización y Habilidades -->
            <div class="bg-white dark:bg-[#1e1e20] shadow-sm rounded-lg border border-gray-100 dark:border-[#2b2b2e] p-6">
                <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2 border-b pb-2 border-gray-100 dark:border-gray-700">
                    <el-icon class="text-primary"><MapLocation /></el-icon> Operación y cobertura
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <el-form-item label="Estado" prop="state">
                        <el-select v-model="form.state" placeholder="Opcional" class="w-full" filterable clearable>
                            <el-option v-for="state in mexicoStates" :key="state" :label="state" :value="state" />
                        </el-select>
                    </el-form-item>

                    <el-form-item label="Ciudad / municipio" prop="city">
                        <el-input v-model="form.city" placeholder="Ej. Guadalajara (Opcional)" />
                    </el-form-item>

                    <el-form-item label="Colonia" prop="colony">
                        <el-input v-model="form.colony" placeholder="Ej. Centro (Opcional)" />
                    </el-form-item>

                    <el-form-item label="Código postal" prop="zip_code">
                        <el-input v-model="form.zip_code" placeholder="Ej. 44100" maxlength="5" />
                    </el-form-item>

                    <el-form-item label="Radio de cobertura (Km)" prop="coverage_radius_km" class="md:col-span-2">
                        <div class="flex items-center gap-4 w-full">
                            <el-slider v-model="form.coverage_radius_km" :min="1" :max="100" class="flex-1 coverage-slider" />
                            <span class="font-bold text-gray-600 w-16 text-right">{{ form.coverage_radius_km }} Km</span>
                        </div>
                        <p class="text-xs text-gray-400 mt-1">Distancia máxima que el técnico está dispuesto a desplazarse desde su base.</p>
                    </el-form-item>

                    <el-divider class="md:col-span-2" />

                    <el-form-item prop="specialties" class="md:col-span-2">
                        <template #label>
                            <div class="flex items-center gap-2">
                                <span>Especialidades y habilidades</span>
                                <el-tooltip content="Gestionar catálogo de especialidades" placement="top">
                                    <el-button
                                        size="small"
                                        circle
                                        plain
                                        type="primary"
                                        class="!w-6 !h-6"
                                        @click="openSpecialtyModal()"
                                    >
                                        <el-icon><Setting /></el-icon>
                                    </el-button>
                                </el-tooltip>
                            </div>
                        </template>
                        <el-select
                            v-model="form.specialties"
                            multiple
                            filterable
                            allow-create
                            default-first-option
                            placeholder="Selecciona o escribe nuevas etiquetas (Opcional)"
                            class="w-full"
                        >
                            <template #prefix><el-icon><Tools /></el-icon></template>
                            <el-option
                                v-for="item in sortedSpecialties"
                                :key="item"
                                :label="item"
                                :value="item"
                            />
                        </el-select>
                        <p class="text-xs text-gray-400 mt-1">Puedes escribir una nueva especialidad y presionar Enter para agregarla.</p>
                    </el-form-item>
                </div>
            </div>

            <!-- 3. Cuentas bancarias (solo edición) -->
            <div v-if="isEdit && technician" class="bg-white dark:bg-[#1e1e20] shadow-sm rounded-lg border border-gray-100 dark:border-[#2b2b2e] p-6">
                <BankAccountsTab :technician="technician" />
            </div>
        </div>

        <!-- COLUMNA DERECHA: Fiscal y Extras -->
        <div class="lg:col-span-1 space-y-6">
            
            <!-- 4. Gestión de Estatus (SOLO EN EDICIÓN) -->
            <div v-if="isEdit" class="bg-white dark:bg-[#1e1e20] shadow-sm rounded-lg border border-gray-100 dark:border-[#2b2b2e] p-6">
                <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2 border-b pb-2 border-gray-100 dark:border-gray-700">
                    <el-icon class="text-primary"><Tools /></el-icon> Estatus operativo
                </h3>
                
                <el-form-item label="Estatus actual" prop="status">
                    <el-select v-model="form.status" class="w-full">
                        <el-option label="En revisión" value="En revisión" />
                        <el-option label="Activo" value="Activo" />
                        <el-option label="Inactivo" value="Inactivo" />
                        <el-option label="Vetado" value="Vetado" />
                    </el-select>
                </el-form-item>

                <el-form-item label="Calificación general" prop="rating_avg" class="mt-4">
                    <el-rate v-model="form.rating_avg" allow-half />
                    <p class="text-xs text-gray-400 mt-1">Refleja el desempeño general del técnico.</p>
                </el-form-item>
            </div>

            <!-- 5. Datos Fiscales -->
            <div class="bg-white dark:bg-[#1e1e20] shadow-sm rounded-lg border border-gray-100 dark:border-[#2b2b2e] p-6">
                <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2 border-b pb-2 border-gray-100 dark:border-gray-700">
                    <el-icon class="text-primary"><Document /></el-icon> Datos fiscales
                </h3>

                <el-form-item label="Razón social" prop="legal_name">
                    <el-input v-model="form.legal_name" placeholder="Opcional" />
                </el-form-item>

                <el-form-item label="RFC" prop="rfc">
                    <el-input v-model="form.rfc" placeholder="ABCD123456XYZ" class="uppercase" />
                </el-form-item>

                <el-form-item :label="isEdit ? 'Actualizar constancia fiscal' : 'Constancia de situación fiscal'">
                    <el-upload
                        class="upload-demo w-full"
                        drag
                        action="#"
                        :auto-upload="false"
                        :on-change="(file) => $emit('tax-file-change', file)"
                        :on-remove="() => $emit('tax-file-remove')"
                        :limit="1"
                        accept=".pdf,.jpg,.png,.jpeg"
                    >
                        <el-icon class="el-icon--upload"><upload-filled /></el-icon>
                        <div class="el-upload__text text-xs">
                            Arrastra archivo o <em>haz clic</em>
                        </div>
                    </el-upload>
                    <p class="text-xs text-gray-400 mt-1" v-if="form.tax_file">
                        Archivo seleccionado: {{ form.tax_file.name }}
                    </p>
                </el-form-item>
            </div>

            <!-- 5. Nómina y asistencia -->
            <div class="bg-white dark:bg-[#1e1e20] shadow-sm rounded-lg border border-gray-100 dark:border-[#2b2b2e] p-6 pb-2">
                <PayrollProfileFields
                    :form="form"
                    :show-payroll-fields="false"
                    :internal="Boolean(form.is_internal)"
                    :shifts="shifts"
                />
            </div>

            <!-- 6. Notas Internas y Submit -->
            <div class="bg-white dark:bg-[#1e1e20] shadow-sm rounded-lg border border-gray-100 dark:border-[#2b2b2e] p-6">
                <el-form-item label="Notas internas (bitácora)">
                    <el-input 
                        v-model="form.internal_notes" 
                        type="textarea" 
                        :rows="3" 
                        placeholder="Comentarios opcionales sobre la contratación, referencias, etc." 
                    />
                </el-form-item>

                <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-700">
                    <!-- Se inyectarán los botones de guardar y cancelar desde el componente padre -->
                    <slot name="actions"></slot>
                </div>
            </div>

        </div>

        <!-- Modal: Gestión de especialidades y habilidades -->
        <el-dialog
            v-model="showSpecialtyModal"
            :title="editingSpecialty ? 'Editar especialidad' : 'Nueva especialidad'"
            width="500px"
            destroy-on-close
        >
            <el-form
                ref="specialtyFormRef"
                :model="specialtyForm"
                :rules="specialtyRules"
                label-position="top"
                @submit.prevent="saveSpecialty"
            >
                <el-form-item label="Nombre" prop="name">
                    <el-input v-model="specialtyForm.name" placeholder="Ej. Instalación de paneles solares" />
                </el-form-item>
            </el-form>

            <!-- Existing specialties list -->
            <div class="mt-6 border-t border-gray-100 dark:border-gray-700 pt-4">
                <h4 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">Especialidades existentes</h4>
                <div v-loading="loadingSpecialties" class="space-y-2 max-h-60 overflow-y-auto min-h-[60px]">
                    <div
                        v-for="item in specialtyItems"
                        :key="item.id"
                        class="flex items-center justify-between p-2 rounded-lg border border-gray-100 dark:border-gray-700"
                    >
                        <span class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ item.name }}</span>
                        <div class="flex items-center gap-1">
                            <el-button
                                size="small"
                                type="primary"
                                plain
                                @click="openSpecialtyModal(item)"
                            >
                                Editar
                            </el-button>
                            <el-button
                                size="small"
                                type="danger"
                                plain
                                @click="deleteSpecialty(item)"
                            >
                                Eliminar
                            </el-button>
                        </div>
                    </div>
                    <el-empty v-if="!loadingSpecialties && specialtyItems.length === 0" description="Sin especialidades aún" :image-size="40" />
                </div>
            </div>

            <template #footer>
                <el-button @click="showSpecialtyModal = false">Cancelar</el-button>
                <el-button type="primary" color="#f26c17" @click="saveSpecialty" :loading="savingSpecialty">
                    {{ editingSpecialty ? 'Actualizar' : 'Crear' }}
                </el-button>
            </template>
        </el-dialog>
    </div>
</template>

<style scoped>
.uppercase :deep(input) {
    text-transform: uppercase;
}

/* FIX PARA EL SLIDER */
:deep(.el-slider__runway) {
    background-color: #e4e7ed !important;
}
.dark :deep(.el-slider__runway) {
    background-color: #4c4d4f !important;
}

:deep(.el-slider__bar) {
    background-color: #f26c17;
}

:deep(.el-slider__button) {
    border-color: #f26c17;
}

/* ESTILOS AVATAR UPLOAD */
.avatar-uploader :deep(.el-upload) {
    border-radius: 50%;
    cursor: pointer;
    position: relative;
    overflow: hidden;
}
</style>