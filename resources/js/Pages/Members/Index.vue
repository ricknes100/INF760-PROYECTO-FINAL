<script setup>
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { useFormat } from '@/Composables/useFormat';
import { Pencil, SchoolBus, X, XCircle, InfoCircle, Plus, User, UserIdCard, CalendarEvent, Phone, Envelope } from '@boxicons/vue';
import {
    TransitionRoot,
    TransitionChild,
    Dialog,
    DialogPanel,
    DialogTitle,
} from '@headlessui/vue';

const props = defineProps({
    members: Object
})

const { can } = useAuth();
const { formatDate } = useFormat();

const isOpenModalCreate = ref(false);
const isOpenModalCreateVehicle = ref(false);
const isOpenModalShow = ref(false);

function closeModalCreate() {
    isOpenModalCreate.value = false;
}
function openModalCreate() {
    isOpenModalCreate.value = true;
}

function closeModalCreateVehicle() {
    isOpenModalCreateVehicle.value = false;
}
function openModalCreateVehicle() {
    isOpenModalCreateVehicle.value = true;
}

function closeModalShow() {
    isOpenModalShow.value = false;
}
function openModalShow() {
    isOpenModalShow.value = true;
}
</script>

<template>

    <Head title="Afiliados" />

    <AuthenticatedLayout>
        <div className="flex-1 content">
            <div className="flex items-center justify-between px-8 py-6">
                <h1 className="text-2xl text-slate-700">Afiliados</h1>
                <button @click="openModalCreate" class="btn btn-primary">
                    <Plus />
                    Agregar afiliado
                </button>
            </div>
            <div class="px-8">
                <h2 class="text-xl text-slate-700 font-medium">Listado de afiliados</h2>
                <div class="overflow-hidden rounded-lg border border-gray-200 mt-4">
                    <table>
                        <thead class="text-slate-700 text-sm bg-primary/10">
                            <tr>
                                <th>Nombre completo</th>
                                <th>CI</th>
                                <th>Teléfono</th>
                                <th>Fecha Afiliación</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="member in members.data" :key="member.id" class="border-t border-gray-200 text-gray-600">
                                <td class="flex items-center gap-4 text-gray-800 font-medium">
                                    <div class="h-10 w-10 rounded-full object-cover object-top bg-gray-200" />
                                    {{ member.person.full_name }}
                                </td>
                                <td>{{ member.person.ci }}</td>
                                <td>{{ member.person.phone }}</td>
                                <td>{{ formatDate(member.affiliation_date) }}</td>
                                <td>
                                    <span class="badge badge-success">
                                        {{ member.status }}
                                    </span>
                                </td>
                                <td class="text-slate-500">
                                    <button v-if="can('members.edit')" class="btn-icon" @click="openModalShow">
                                        <Pencil />
                                    </button>

                                    <button v-if="can('members.delete')" class="btn-icon">
                                        <XCircle />
                                    </button>

                                    <button v-if="can('members.view')" class="btn-icon" @click="openModalCreateVehicle">
                                        <SchoolBus />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <TransitionRoot appear :show="isOpenModalCreate" as="template">
            <Dialog as="div" @close="closeModalCreate" class="relative z-10">
                <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0"
                    enter-to="opacity-100" leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                    <div class="fixed inset-0 bg-black/25" />
                </TransitionChild>

                <div class="fixed inset-0 overflow-y-auto">
                    <div class="flex min-h-full items-center justify-center p-4 text-center">
                        <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                            enter-to="opacity-100 scale-100" leave="duration-200 ease-in"
                            leave-from="opacity-100 scale-100" leave-to="opacity-0 scale-95">

                            <DialogPanel
                                class="w-1/2 min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                                <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900">
                                    Nuevo Afiliado
                                </DialogTitle>

                                <div className="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                    <button type="button" class="fill-slate-500 text-slate-500"
                                        @click="closeModalCreate">
                                        <X />
                                    </button>
                                </div>

                                <div className="w-full h-full flex flex-col">
                                    <form autoComplete="off">
                                        <div class="flex max-sm:flex-col gap-8 mb-8">
                                            <div class="flex flex-1 flex-col gap-4">
                                                <h3 class="font-semibold text-slate-700 text-base">Datos personales</h3>
                                                <div>
                                                    <label htmlFor="firstName"
                                                        class="text-slate-600 mb-2">Nombres</label>
                                                    <input type="text" id="firstName" name="firstName" class="input" />
                                                </div>
                                                <div>
                                                    <label htmlFor="lastName"
                                                        class="text-slate-600 mb-2">Apellidos</label>
                                                    <input type="text" id="lastName" name="lastName" class="input" />
                                                </div>
                                                <div>
                                                    <label htmlFor="ci" class="text-slate-600 mb-2">Carnet de
                                                        Identidad</label>
                                                    <input type="number" id="ci" name="ci" class="input" />
                                                </div>
                                                <div class="flex gap-4">
                                                    <div class="flex-1">
                                                        <label htmlFor="birthDate" class="text-slate-600 mb-2">Fecha
                                                            nacimiento</label>
                                                        <input type="date" id="birthDate" name="birthDate"
                                                            class="input" />
                                                    </div>
                                                    <div class="flex-1">
                                                        <label htmlFor="phone" class="text-slate-600 mb-2">Nro. de
                                                            celular</label>
                                                        <input type="number" id="phone" name="phone" class="input" />
                                                    </div>
                                                </div>
                                                <div>
                                                    <label htmlFor="photo"
                                                        class="text-slate-600 mb-2">Fotografía</label>
                                                    <input type="file" id="photo" name="photo" />
                                                </div>

                                            </div>
                                            <div class="flex flex-1 flex-col gap-4">
                                                <h3 class="font-semibold text-slate-700 text-base">Documentos</h3>
                                                <div>
                                                    <label htmlFor="nroLicense" class="text-slate-600 mb-2">Nro. de
                                                        licencia</label>
                                                    <input type="number" id="nroLicense" name="nroLicense"
                                                        class="input" />
                                                </div>
                                                <div>
                                                    <label htmlFor="expirationDate"
                                                        class="text-slate-600 mb-2">Vencimiento</label>
                                                    <input type="date" id="expirationDate" name="expirationDate"
                                                        class="input" />
                                                </div>

                                            </div>
                                        </div>

                                        <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                            <button type="button" class="btn btn-light"
                                                @click="closeModalCreate">Cancelar</button>
                                            <button type="submit" class="btn btn-primary">Guardar</button>
                                        </div>
                                    </form>
                                </div>
                            </DialogPanel>
                        </TransitionChild>
                    </div>
                </div>
            </Dialog>
        </TransitionRoot>

        <TransitionRoot appear :show="isOpenModalCreateVehicle" as="template">
            <Dialog as="div" @close="closeModalCreateVehicle" class="relative z-10">
                <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0"
                    enter-to="opacity-100" leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                    <div class="fixed inset-0 bg-black/25" />
                </TransitionChild>

                <div class="fixed inset-0 overflow-y-auto">
                    <div class="flex min-h-full items-center justify-center p-4 text-center">
                        <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                            enter-to="opacity-100 scale-100" leave="duration-200 ease-in"
                            leave-from="opacity-100 scale-100" leave-to="opacity-0 scale-95">

                            <DialogPanel
                                class="w-[45%] min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                                <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900">
                                    Vehiculos
                                </DialogTitle>

                                <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                    <button type="button" class="fill-slate-500 text-slate-500"
                                        @click="closeModalCreateVehicle">
                                        <X />
                                    </button>
                                </div>

                                <div class="w-full h-full flex flex-col">
                                    <form onSubmit={onSubmit} autoComplete="off">
                                        <div class="flex max-sm:flex-col gap-12 mb-8">
                                            <div class="flex w-2/5 flex-col gap-4">
                                                <h3 class="font-semibold text-slate-700 text-base">Listado de vehículos
                                                </h3>

                                                <div
                                                    class="bg-danger/20 p-2 rounded-lg fill-danger flex space-x-1 items-center text-danger">
                                                    <InfoCircle />
                                                    <span class="text-sm text-center">No hay vehículos registrados</span>
                                                </div>

                                                <!-- <div class="flex items-center justify-between">
                                                    <div>
                                                        <h6 class="font-semibold text-[15px]">Marca</h6>
                                                        <p class="text-sm">Placa</p>
                                                    </div>
                                                    <img src={MicroBus} alt="" />
                                                </div> -->

                                                <button type="button" class="btn btn-outline-primary">Agregar vehículo</button>
                                            </div>

                                            <div class="flex flex-1 flex-col gap-4">
                                                <h3 class="font-semibold text-slate-700 text-base">Nuevo vehículo
                                                </h3>
                                                <div>
                                                    <label htmlFor="plate" class="text-slate-600 mb-1">Placa</label>
                                                    <input type="text" id="plate" name="plate" class="input" />
                                                </div>
                                                <div>
                                                    <label class="text-slate-600">Marca</label>
                                                    <select name="brand"
                                                        class="w-full py-2.5 px-4 border rounded-md border-gray-400 focus:ring-primary focus:outline-none">
                                                        <option value="brandName" key="brandName">brandName</option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label htmlFor="model" class="text-slate-600">Modelo</label>
                                                    <input type="text" id="model" name="model" class="input" />
                                                </div>
                                                <div>
                                                    <label htmlFor="ruat" class="text-slate-600">RUAT</label>
                                                    <input type="text" id="ruat" name="ruat" class="input" />
                                                </div>
                                            </div>
                                        </div>

                                        <div class="pt-4 flex gap-2 justify-end border-t border-gray-300">
                                            <button type="button"
                                                    class="btn btn-light"
                                                    @click="closeModalCreateVehicle">Cancelar
                                            </button>
                                            <button type="submit"
                                                    class="btn btn-primary">Guardar
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </DialogPanel>
                        </TransitionChild>
                    </div>
                </div>
            </Dialog>
        </TransitionRoot>

        <TransitionRoot appear :show="isOpenModalShow" as="template">
            <Dialog as="div" @close="closeModalShow" class="relative z-10">
                <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0"
                    enter-to="opacity-100" leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                    <div class="fixed inset-0 bg-black/25" />
                </TransitionChild>

                <div class="fixed inset-0 overflow-y-auto">
                    <div class="flex min-h-full items-center justify-center p-4 text-center">
                        <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                            enter-to="opacity-100 scale-100" leave="duration-200 ease-in"
                            leave-from="opacity-100 scale-100" leave-to="opacity-0 scale-95">

                            <DialogPanel
                                class="w-[45%] min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                                <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                    <button type="button" class="fill-slate-500 text-slate-500"
                                        @click="closeModalShow">
                                        <X />
                                    </button>
                                </div>

                                <div class="flex flex-col gap-2">
                                    <img src="https://img.magnific.com/foto-gratis/joven-hombre-barbudo-camisa-rayas_273609-5677.jpg?semt=ais_hybrid&w=740&q=80" class="bg-gray-100 h-20 w-20 rounded-full object-cover object-top"/>
                                    <div class="flex items-center gap-x-2">
                                        <h3 class="text-slate-700 text-xl">Juan Perez</h3>
                                        <span class="badge badge-success">Activo</span>
                                    </div>
                                    <div class="text-slate-500 flex items-center gap-x-2 text-sm">
                                        <CalendarEvent size="sm"/>
                                        Fecha afiliación: 02/03/2010
                                    </div>
                                </div>

                                <div class="mt-6">
                                    <h3>Datos personales</h3>
                                    <div class="grid grid-cols-3 gap-x-8 gap-y-4 mt-2">
                                        <div class="flex gap-x-2 items-center">
                                            <User class="text-slate-500"/>
                                            <div>
                                               <span class="text-slate-500 text-sm font-medium">Nombre completo</span>
                                               <p>Juan Perez</p>
                                            </div>
                                        </div>
                                        <div class="flex gap-x-2 items-center">
                                            <UserIdCard class="text-slate-500"/>
                                            <div>
                                               <span class="text-slate-500 text-sm font-medium">Carnet de Identidad</span>
                                               <p>12345678</p>
                                            </div>
                                        </div>
                                        <div class="flex gap-x-2 items-center">
                                            <CalendarEvent class="text-slate-500"/>
                                            <div>
                                               <span class="text-slate-500 text-sm font-medium">Fecha nacimiento</span>
                                               <p>02/10/1990</p>
                                            </div>
                                        </div>
                                        <div class="flex gap-x-2 items-center">
                                            <Phone class="text-slate-500"/>
                                            <div>
                                               <span class="text-slate-500 text-sm font-medium">Teléfono</span>
                                               <p>70123456</p>
                                            </div>
                                        </div>
                                        <div class="flex gap-x-2 items-center">
                                            <Envelope class="text-slate-500"/>
                                            <div>
                                               <span class="text-slate-500 text-sm font-medium">Correo electrónico</span>
                                               <p>juan@sindicato.com</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-6">
                                    <h3>Documentos</h3>
                                    <div class="grid grid-cols-3 gap-x-8 gap-y-4 mt-2">
                                        <div class="flex gap-x-2 items-center">
                                            <UserIdCard class="text-slate-500"/>
                                            <div>
                                               <span class="text-slate-500 text-sm font-medium">Licencia de conducir</span>
                                               <p>12345678</p>
                                            </div>
                                        </div>
                                        <div class="flex gap-x-2 items-center">
                                            <CalendarEvent class="text-slate-500"/>
                                            <div>
                                               <span class="text-slate-500 text-sm font-medium">Fecha vencimiento</span>
                                               <p>20/05/2027</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </DialogPanel>
                        </TransitionChild>
                    </div>
                </div>
            </Dialog>
        </TransitionRoot>
    </AuthenticatedLayout>
</template>
