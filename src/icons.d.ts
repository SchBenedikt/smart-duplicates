// The icon package ships type files that TypeScript cannot resolve
// through its package exports. Declare the used icon components here.
declare module 'vue-material-design-icons/*.vue' {
	import type { DefineComponent } from 'vue'

	const component: DefineComponent<object, object, unknown>
	export default component
}
